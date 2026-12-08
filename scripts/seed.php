<?php
declare(strict_types=1);

/**
 * Заполнение БД учебными данными (все данные вымышленные).
 * Функция детерминирована: при одинаковых аргументах результат одинаков.
 */
function seed_demo(PDO $pdo, int $requests = 52, int $seed = 2026, string $password = 'demo12345'): array
{
    mt_srand($seed);
    $departments = ['Отделение информационных систем', 'Отделение программирования', 'Общеобразовательные дисциплины', 'Административно-хозяйственная часть'];
    $users = [
        ['ivanova', 'Иванова Анна Андреевна', 'requester', 1],
        ['smirnov', 'Смирнов Павел Игоревич', 'requester', 2],
        ['kuznetsova', 'Кузнецова Ольга Сергеевна', 'requester', 3],
        ['volkov', 'Волков Денис Николаевич', 'requester', 4],
        ['petrov', 'Петров Сергей Михайлович', 'approver', 1],
        ['sokolova', 'Соколова Елена Викторовна', 'approver', 4],
    ];
    $things = [
        ['Картридж для принтера', 245000], ['Бумага А4, пачка 500 листов', 52000], ['Маркер для доски', 8900],
        ['Мышь компьютерная', 49000], ['Клавиатура', 89000], ['Патч-корд 1 м', 15000], ['Флеш-накопитель 32 ГБ', 45000],
        ['Тетрадь 48 листов', 3500], ['Лицензия на учебное ПО', 1200000], ['Настольная лампа', 129000],
        ['Набор отвёрток', 79000], ['Кабель HDMI 2 м', 35000], ['Маркерная доска', 640000], ['Папка-регистратор', 11000],
        ['Степлер', 24000], ['Наушники', 119000], ['Веб-камера', 290000], ['Удлинитель на 5 розеток', 69000],
    ];
    $themes = ['для кабинета', 'для лаборатории', 'для мастерской', 'для библиотеки', 'для учебной группы'];
    $comments = ['Уточните количество и цену', 'Нет обоснования закупки', 'Превышен учебный лимит подразделения', 'Исправьте наименования позиций'];

    $pdo->beginTransaction();
    $dep = $pdo->prepare('INSERT INTO departments (name) VALUES (?)');
    foreach ($departments as $name) {
        $dep->execute([$name]);
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $usr = $pdo->prepare('INSERT INTO users (login, full_name, password_hash, role, department_id) VALUES (?,?,?,?,?)');
    foreach ($users as $u) {
        $usr->execute([$u[0], $u[1], $hash, $u[2], $u[3]]);
    }
    $requesters = [1, 2, 3, 4];
    $approvers = [5, 6];
    $weights = ['draft' => 12, 'submitted' => 14, 'approved' => 16, 'rejected' => 10];
    $bag = [];
    foreach ($weights as $s => $w) {
        $bag = array_merge($bag, array_fill(0, $w, $s));
    }
    $reqIns = $pdo->prepare('INSERT INTO purchase_requests (title, description, department_id, author_id, status, created_at, updated_at, decided_at) VALUES (?,?,?,?,?,?,?,?)');
    $itemIns = $pdo->prepare('INSERT INTO request_items (request_id, name, quantity, unit_price_kop) VALUES (?,?,?,?)');
    $logIns = $pdo->prepare('INSERT INTO approval_log (request_id, user_id, action, comment, created_at) VALUES (?,?,?,?,?)');
    $base = strtotime('2026-09-01 09:00:00');
    $counts = ['requests' => 0, 'items' => 0, 'log' => 0];
    for ($i = 0; $i < $requests; $i++) {
        $status = $bag[mt_rand(0, count($bag) - 1)];
        $author = $requesters[mt_rand(0, 3)];
        $depId = $users[$author - 1][3];
        $thing = $things[mt_rand(0, count($things) - 1)];
        $title = $thing[0] . ' ' . $themes[mt_rand(0, 4)] . ' №' . mt_rand(1, 40);
        $title = mb_substr($title, 0, 120);
        $created = $base + mt_rand(0, 95 * 86400);
        $createdS = date('Y-m-d H:i:s', $created);
        $updated = $created + mt_rand(600, 5 * 86400);
        $decided = in_array($status, ['approved', 'rejected'], true) ? date('Y-m-d H:i:s', $updated) : null;
        $reqIns->execute([$title, 'Учебная закупка: ' . mb_strtolower($thing[0]) . ', плановое пополнение.', $depId, $author, $status, $createdS, date('Y-m-d H:i:s', $updated), $decided]);
        $rid = (int) $pdo->lastInsertId();
        $counts['requests']++;
        $n = mt_rand(1, 4);
        $zeroAt = ($status !== 'approved' && mt_rand(1, 100) <= 18) ? mt_rand(0, $n - 1) : -1;
        for ($k = 0; $k < $n; $k++) {
            $t = $things[mt_rand(0, count($things) - 1)];
            $qty = mt_rand(1, 20);
            $price = (int) round($t[1] * (mt_rand(90, 110) / 100));
            if ($k === $zeroAt) {
                if (mt_rand(0, 1)) { $qty = 0; } else { $price = 0; }
            }
            $itemIns->execute([$rid, $t[0], $qty, $price]);
            $counts['items']++;
        }
        if ($status !== 'draft') {
            $logIns->execute([$rid, $author, 'submit', '', date('Y-m-d H:i:s', $created + 300)]);
            $counts['log']++;
        }
        if ($status === 'approved') {
            $logIns->execute([$rid, $approvers[mt_rand(0, 1)], 'approve', '', date('Y-m-d H:i:s', $updated)]);
            $counts['log']++;
        } elseif ($status === 'rejected') {
            $logIns->execute([$rid, $approvers[mt_rand(0, 1)], 'reject', $comments[mt_rand(0, 3)], date('Y-m-d H:i:s', $updated)]);
            $counts['log']++;
        }
    }
    $pdo->commit();
    return $counts + ['users' => count($users), 'departments' => count($departments)];
}
