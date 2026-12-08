<?php
declare(strict_types=1);

/** Доступ к данным заявок. */
final class Requests
{
    /** Список заявок одной страницы (версия 0.4: данные подразделения, автора и суммы читаются отдельными запросами). */
    /** Условие видимости: заявитель видит только свои заявки, согласующий – все, кроме чужих черновиков. */
    public static function visibility(array $user): array
    {
        return $user['role'] === 'approver' ? ["r.status <> 'draft'", []] : ['r.author_id = ?', [(int) $user['id']]];
    }

    public static function canView(array $r, array $user): bool
    {
        return $user['role'] === 'approver' ? $r['status'] !== 'draft' : (int) $r['author_id'] === (int) $user['id'];
    }

    /**
     * Страница списка с поиском по названию и описанию и фильтром по статусу.
     * Версия 0.11: подразделение, автор и сумма читаются одним запросом (в версии 0.7 – отдельными запросами для каждой строки).
     */
    public static function page(array $user, array $f, int $page, int $per): array
    {
        [$vis, $vp] = self::visibility($user);
        $where = [$vis];
        $params = $vp;
        if ($f['q'] !== '') {
            $where[] = "(ulower(r.title) LIKE ? ESCAPE '\\' OR ulower(r.description) LIKE ? ESCAPE '\\')";
            $like = '%' . addcslashes(mb_strtolower($f['q']), '%_\\') . '%';
            array_push($params, $like, $like);
        }
        if ($f['status'] !== '') {
            $where[] = 'r.status = ?';
            $params[] = $f['status'];
        }
        $w = implode(' AND ', $where);
        $total = (int) Db::val("SELECT COUNT(*) FROM purchase_requests r WHERE {$w}", $params);
        // Один запрос вместо отдельных запросов для каждой строки: подразделение и автор присоединяются, сумма считается подзапросом.
        $rows = Db::all("SELECT r.*, d.name AS department, u.full_name AS author,
                (SELECT COALESCE(SUM(i.quantity * i.unit_price_kop), 0) FROM request_items i WHERE i.request_id = r.id) AS total_kop,
                (SELECT COUNT(*) FROM request_items i WHERE i.request_id = r.id) AS items_count
            FROM (SELECT * FROM purchase_requests r WHERE {$w} ORDER BY r.id DESC LIMIT ? OFFSET ?) r
            JOIN departments d ON d.id = r.department_id JOIN users u ON u.id = r.author_id
            ORDER BY r.id DESC", array_merge($params, [$per, ($page - 1) * $per]));
        return ['rows' => $rows, 'total' => $total];
    }

    public static function find(int $id): ?array
    {
        $r = Db::one('SELECT r.*, d.name AS department, u.full_name AS author FROM purchase_requests r
                      JOIN departments d ON d.id = r.department_id JOIN users u ON u.id = r.author_id WHERE r.id = ?', [$id]);
        if ($r === null) {
            return null;
        }
        $r['items'] = Db::all('SELECT * FROM request_items WHERE request_id = ? ORDER BY id', [$id]);
        $r['total_kop'] = array_sum(array_map(fn ($i) => $i['quantity'] * $i['unit_price_kop'], $r['items']));
        $r['log'] = Db::all('SELECT l.*, u.full_name FROM approval_log l JOIN users u ON u.id = l.user_id WHERE l.request_id = ? ORDER BY l.id', [$id]);
        return $r;
    }

    /** Заявку можно изменять и удалять только автору и только в статусах «Черновик» и «Отклонена». */
    public static function canEdit(array $r, ?array $user): bool
    {
        return $user !== null && (int) $r['author_id'] === (int) $user['id'] && in_array($r['status'], ['draft', 'rejected'], true);
    }

    /**
     * Серверная проверка формы. Возвращает [данные, ошибки].
     * Нулевое количество и цена допускаются в черновике (их блокирует согласование), отрицательные и нечисловые – нет.
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $title = trim((string) ($in['title'] ?? ''));
        $desc = trim((string) ($in['description'] ?? ''));
        $dep = (int) ($in['department_id'] ?? 0);
        if (mb_strlen($title) < 3 || mb_strlen($title) > 120) {
            $errors['title'] = 'Укажите название от 3 до 120 символов';
        }
        if (mb_strlen($desc) > 1000) {
            $errors['description'] = 'Описание не длиннее 1000 символов';
        }
        if ($dep < 1 || Db::val('SELECT COUNT(*) FROM departments WHERE id = ?', [$dep]) === 0) {
            $errors['department_id'] = 'Выберите подразделение из списка';
        }
        $items = [];
        $names = (array) ($in['item_name'] ?? []);
        $qtys = (array) ($in['item_qty'] ?? []);
        $prices = (array) ($in['item_price'] ?? []);
        foreach ($names as $k => $name) {
            $name = trim((string) $name);
            $q = trim((string) ($qtys[$k] ?? ''));
            $p = trim((string) ($prices[$k] ?? ''));
            $row = ['name' => $name, 'qty_raw' => $q, 'price_raw' => $p, 'quantity' => 0, 'unit_price_kop' => 0, 'errors' => []];
            if ($name === '' && $q === '' && $p === '') {
                continue; // пустая строка формы пропускается
            }
            if ($name === '' || mb_strlen($name) > 120) {
                $row['errors']['name'] = 'Наименование: от 1 до 120 символов';
            }
            if (!preg_match('/^\d{1,6}$/', $q)) {
                $row['errors']['qty'] = 'Количество: целое число не меньше 0';
            } else {
                $row['quantity'] = (int) $q;
            }
            $kop = Money::parse($p);
            if ($kop === null) {
                $row['errors']['price'] = 'Цена: число не меньше 0, не более двух знаков после запятой';
            } else {
                $row['unit_price_kop'] = $kop;
            }
            $items[] = $row;
        }
        if (!$items) {
            $errors['items'] = 'Добавьте хотя бы одну позицию';
        }
        foreach ($items as $row) {
            if ($row['errors']) {
                $errors['items_rows'] = true;
            }
        }
        return [['title' => $title, 'description' => $desc, 'department_id' => $dep, 'items' => $items], $errors];
    }

    public static function create(array $d, int $authorId): int
    {
        return Db::tx(function () use ($d, $authorId): int {
            Db::exec('INSERT INTO purchase_requests (title, description, department_id, author_id) VALUES (?,?,?,?)',
                [$d['title'], $d['description'], $d['department_id'], $authorId]);
            $id = Db::lastId();
            self::saveItems($id, $d['items']);
            return $id;
        });
    }

    public static function update(int $id, array $d): void
    {
        Db::tx(function () use ($id, $d): void {
            Db::exec("UPDATE purchase_requests SET title = ?, description = ?, department_id = ?, updated_at = datetime('now') WHERE id = ?",
                [$d['title'], $d['description'], $d['department_id'], $id]);
            Db::exec('DELETE FROM request_items WHERE request_id = ?', [$id]);
            self::saveItems($id, $d['items']);
        });
    }

    public static function delete(int $id): void
    {
        Db::exec('DELETE FROM purchase_requests WHERE id = ?', [$id]); // позиции и журнал удаляются каскадно
    }

    private static function saveItems(int $id, array $items): void
    {
        foreach ($items as $row) {
            Db::exec('INSERT INTO request_items (request_id, name, quantity, unit_price_kop) VALUES (?,?,?,?)',
                [$id, $row['name'], $row['quantity'], $row['unit_price_kop']]);
        }
    }

    public static function departments(): array
    {
        return Db::all('SELECT id, name FROM departments ORDER BY name');
    }
}
