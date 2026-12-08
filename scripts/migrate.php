<?php
declare(strict_types=1);

// Создание/обновление БД из db/migrations/*.sql, при необходимости – учебные данные.
// Запуск: php scripts/migrate.php [--db=путь] [--fresh] [--seed] [--requests=52]
$root = dirname(__DIR__);
$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $a, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    }
}
$dbPath = (string) ($opts['db'] ?? ($root . '/storage/zakupki.sqlite'));
if (isset($opts['fresh']) && is_file($dbPath)) {
    unlink($dbPath);
}
if (!is_dir(dirname($dbPath))) {
    mkdir(dirname($dbPath), 0775, true);
}
$pdo = new PDO('sqlite:' . $dbPath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL DEFAULT (datetime(\'now\')))');
$done = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob($root . '/db/migrations/*.sql');
sort($files);
foreach ($files as $file) {
    $version = basename($file);
    if (in_array($version, $done, true)) {
        continue;
    }
    $pdo->beginTransaction();
    $pdo->exec((string) file_get_contents($file));
    $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
    $pdo->commit();
    echo "применена миграция {$version}\n";
}
if (isset($opts['seed'])) {
    require __DIR__ . '/seed.php';
    $has = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($has > 0) {
        fwrite(STDERR, "БД уже содержит данные, заполнение пропущено (используйте --fresh)\n");
    } else {
        $c = seed_demo($pdo, (int) ($opts['requests'] ?? 52));
        echo 'данные: ' . implode(', ', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($c), $c)) . "\n";
    }
}
echo "БД готова: {$dbPath}\n";
