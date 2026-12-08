<?php
declare(strict_types=1);

// Добавление учётной записи: php scripts/add_user.php логин "ФИО" роль(requester|approver) пароль [путь_к_БД]
// Повторный логин (без учёта регистра) отклоняется ограничением UNIQUE в БД.
[, $login, $name, $role, $pass] = array_pad($argv, 5, '');
$db = $argv[5] ?? dirname(__DIR__) . '/storage/zakupki.sqlite';
if ($login === '' || $pass === '' || !in_array($role, ['requester', 'approver'], true)) {
    fwrite(STDERR, "Использование: php scripts/add_user.php логин \"ФИО\" requester|approver пароль [БД]\n");
    exit(2);
}
$pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
try {
    $pdo->prepare('INSERT INTO users (login, full_name, password_hash, role) VALUES (?,?,?,?)')
        ->execute([$login, $name, password_hash($pass, PASSWORD_DEFAULT), $role]);
    echo "Пользователь {$login} создан\n";
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'UNIQUE')) {
        fwrite(STDERR, "Логин {$login} уже занят\n");
        exit(1);
    }
    throw $e;
}
