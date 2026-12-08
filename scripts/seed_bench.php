<?php
declare(strict_types=1);

// Большая учебная БД для замеров: php scripts/seed_bench.php --db=путь [--requests=20000]
// Данные детерминированы (seed 2026): одинаковый набор для всех замеров.
require __DIR__ . '/seed.php';
$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) { $opts[$m[1]] = $m[2]; }
}
$db = $opts['db'] ?? dirname(__DIR__) . '/storage/bench.sqlite';
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/migrate.php') . ' --fresh --db=' . escapeshellarg($db) . ' >/dev/null');
$pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$t = microtime(true);
$c = seed_demo($pdo, (int) ($opts['requests'] ?? 20000));
printf("БД %s: заявок %d, позиций %d, записей журнала %d (%.1f с)\n", $db, $c['requests'], $c['items'], $c['log'], microtime(true) - $t);
