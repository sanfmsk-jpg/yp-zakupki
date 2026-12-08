<?php
declare(strict_types=1);

/** Доступ к данным заявок. */
final class Requests
{
    /** Список заявок одной страницы (версия 0.4: данные подразделения, автора и суммы читаются отдельными запросами). */
    public static function page(int $page, int $per): array
    {
        $total = (int) Db::val('SELECT COUNT(*) FROM purchase_requests');
        $rows = Db::all('SELECT * FROM purchase_requests ORDER BY id DESC LIMIT ? OFFSET ?', [$per, ($page - 1) * $per]);
        foreach ($rows as &$r) {
            $r['department'] = Db::val('SELECT name FROM departments WHERE id = ?', [$r['department_id']]);
            $r['author'] = Db::val('SELECT full_name FROM users WHERE id = ?', [$r['author_id']]);
            $r['total_kop'] = (int) Db::val('SELECT COALESCE(SUM(quantity * unit_price_kop), 0) FROM request_items WHERE request_id = ?', [$r['id']]);
            $r['items_count'] = (int) Db::val('SELECT COUNT(*) FROM request_items WHERE request_id = ?', [$r['id']]);
        }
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
}
