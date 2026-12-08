<?php
declare(strict_types=1);

/** Согласование заявок и правило темы: согласование запрещено, если количество или цена позиции не положительны. */
final class Approval
{
    /** Результат проверки: пустая ли заявка и какие позиции нарушают правило. */
    public static function check(int $requestId): array
    {
        $items = Db::all('SELECT id, name, quantity, unit_price_kop FROM request_items WHERE request_id = ? ORDER BY id', [$requestId]);
        $bad = [];
        foreach ($items as $i) {
            $why = [];
            if ((int) $i['quantity'] <= 0) {
                $why[] = 'количество ' . (int) $i['quantity'];
            }
            if ((int) $i['unit_price_kop'] <= 0) {
                $why[] = 'цена ' . Money::fmt((int) $i['unit_price_kop']);
            }
            if ($why) {
                $bad[] = ['name' => $i['name'], 'why' => implode(', ', $why)];
            }
        }
        return ['empty' => !$items, 'bad' => $bad];
    }

    public static function describe(array $check): string
    {
        if ($check['empty']) {
            return 'в заявке нет позиций';
        }
        return implode('; ', array_map(fn ($b) => $b['name'] . ' (' . $b['why'] . ')', $check['bad']));
    }

    /** Отправка на согласование автором. Возвращает false, если статус изменился (повторная отправка). */
    public static function submit(int $id, int $userId): bool
    {
        return Db::tx(function () use ($id, $userId): bool {
            $n = Db::exec("UPDATE purchase_requests SET status = 'submitted', updated_at = datetime('now'), decided_at = NULL
                           WHERE id = ? AND status IN ('draft', 'rejected') AND EXISTS (SELECT 1 FROM request_items WHERE request_id = ?)", [$id, $id]);
            if ($n === 1) {
                Db::exec("INSERT INTO approval_log (request_id, user_id, action) VALUES (?, ?, 'submit')", [$id, $userId]);
            }
            return $n === 1;
        });
    }

    /**
     * Согласование. Возвращает ['ok' => true] или ['ok' => false, 'code' => 409|422, 'message' => ..., 'check' => ...].
     * Проверка правила и смена статуса выполняются в одной транзакции по данным из БД, а не из формы.
     */
    public static function approve(int $id, int $userId): array
    {
        $violation = null;
        $result = Db::tx(function () use ($id, $userId, &$violation): array {
            if (Db::val('SELECT status FROM purchase_requests WHERE id = ?', [$id]) !== 'submitted') {
                return ['ok' => false, 'code' => 409, 'message' => 'Заявка уже не находится на согласовании'];
            }
            $check = self::check($id);
            if ($check['empty'] || $check['bad']) {
                $violation = self::describe($check);
                return ['ok' => false, 'code' => 422, 'message' => 'Согласование запрещено: ' . $violation, 'check' => $check];
            }
            $n = Db::exec("UPDATE purchase_requests SET status = 'approved', decided_at = datetime('now'), updated_at = datetime('now')
                           WHERE id = ? AND status = 'submitted'", [$id]);
            if ($n !== 1) {
                return ['ok' => false, 'code' => 409, 'message' => 'Заявка уже не находится на согласовании'];
            }
            Db::exec("INSERT INTO approval_log (request_id, user_id, action) VALUES (?, ?, 'approve')", [$id, $userId]);
            return ['ok' => true];
        });
        if ($violation !== null) { // попытка фиксируется в журнале, статус заявки не меняется
            Db::exec("INSERT INTO approval_log (request_id, user_id, action, comment) VALUES (?, ?, 'deny', ?)", [$id, $userId, mb_substr($violation, 0, 500)]);
        }
        return $result;
    }

    public static function reject(int $id, int $userId, string $comment): array
    {
        return Db::tx(function () use ($id, $userId, $comment): array {
            $n = Db::exec("UPDATE purchase_requests SET status = 'rejected', decided_at = datetime('now'), updated_at = datetime('now')
                           WHERE id = ? AND status = 'submitted'", [$id]);
            if ($n !== 1) {
                return ['ok' => false, 'code' => 409, 'message' => 'Заявка уже не находится на согласовании'];
            }
            Db::exec("INSERT INTO approval_log (request_id, user_id, action, comment) VALUES (?, ?, 'reject', ?)", [$id, $userId, $comment]);
            return ['ok' => true];
        });
    }
}
