<?php
declare(strict_types=1);

// Восстановление копии в отдельную БД и проверка целостности:
//   php scripts/restore.php копия.sqlite --to=восстановленная.sqlite
$src = $argv[1] ?? null;
$to = null;
foreach (array_slice($argv, 2) as $a) { if (str_starts_with($a, '--to=')) { $to = substr($a, 5); } }
if ($src === null || $to === null || !is_file($src)) { fwrite(STDERR, "Использование: php scripts/restore.php копия.sqlite --to=новая.sqlite\n"); exit(2); }
if (is_file($to)) { fwrite(STDERR, "Файл {$to} уже существует: восстановление не перезаписывает данные\n"); exit(1); }
copy($src, $to);
$pdo = new PDO('sqlite:' . $to, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
$fk = $pdo->query('PRAGMA foreign_key_check')->fetchAll();
echo "Восстановлено в {$to}\nintegrity_check: {$integrity}\nНарушений внешних ключей: " . count($fk) . "\n";
exit($integrity === 'ok' && !$fk ? 0 : 1);
