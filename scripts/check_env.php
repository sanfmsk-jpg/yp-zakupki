<?php
declare(strict_types=1);

// Проверка учебной среды: версия PHP, расширения, SQLite, права на запись.
// Запуск: php scripts/check_env.php  (код возврата 0 — среда пригодна)

$root = dirname(__DIR__);
$errors = 0;

function line(string $name, bool $ok, string $value): void
{
    global $errors;
    if (!$ok) {
        $errors++;
    }
    echo '[' . ($ok ? 'OK ' : 'ERR') . '] ' . mb_str_pad($name, 28) . ' ' . $value . "\n";
}

line('PHP >= 8.2', version_compare(PHP_VERSION, '8.2.0', '>='), PHP_VERSION);

foreach (['pdo_sqlite', 'sqlite3', 'mbstring', 'session', 'openssl', 'curl'] as $ext) {
    line('расширение ' . $ext, extension_loaded($ext), extension_loaded($ext) ? 'загружено' : 'не найдено');
}

if (extension_loaded('pdo_sqlite')) {
    $pdo = new PDO('sqlite::memory:');
    $ver = (string) $pdo->query('SELECT sqlite_version()')->fetchColumn();
    line('SQLite >= 3.35', version_compare($ver, '3.35.0', '>='), $ver);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $fk = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
    line('внешние ключи SQLite', $fk === 1, $fk === 1 ? 'включены' : 'выключены');
}

$hash = password_hash('probe', PASSWORD_DEFAULT);
line('password_hash', $hash !== false && password_verify('probe', $hash), 'хеш создаётся и проверяется');

$storage = $root . '/storage';
line('запись в storage/', is_dir($storage) && is_writable($storage), 'storage/ доступен для записи');

echo $errors === 0 ? "\nИТОГ: среда готова.\n" : "\nИТОГ: найдено проблем: {$errors}.\n";
exit($errors === 0 ? 0 : 1);
