<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Moscow');

// Резервная копия БД: php scripts/backup.php [--db=путь] [--dir=каталог]
// Копия создаётся командой SQLite VACUUM INTO: целостный снимок без блокировки записи дольше одной транзакции.
$o = [];
foreach (array_slice($argv, 1) as $a) { if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) { $o[$m[1]] = $m[2]; } }
$root = dirname(__DIR__);
$db = $o['db'] ?? $root . '/storage/zakupki.sqlite';
$dir = $o['dir'] ?? $root . '/storage/backups';
if (!is_file($db)) { fwrite(STDERR, "БД не найдена\n"); exit(1); }
if (!is_dir($dir)) { mkdir($dir, 0775, true); }
$target = $dir . '/zakupki-' . date('Ymd-His') . '.sqlite';
$pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('VACUUM INTO ' . $pdo->quote($target));
echo "Копия: {$target}\nРазмер: " . filesize($target) . " байт\nSHA-256: " . hash_file('sha256', $target) . "\n";
foreach (['departments', 'users', 'purchase_requests', 'request_items', 'approval_log'] as $t) {
    echo "  {$t}: " . $pdo->query("SELECT COUNT(*) FROM {$t}")->fetchColumn() . "\n";
}
