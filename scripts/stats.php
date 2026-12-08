<?php
declare(strict_types=1);

// Статистика обращений из журнала: php scripts/stats.php [журнал] [--csv=файл]
// Ошибочным считается ответ с кодом 400 и выше (перенаправления 3xx ошибками не являются).
$file = null; $csv = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--csv=')) { $csv = substr($a, 6); } else { $file = $a; }
}
$file ??= dirname(__DIR__) . '/storage/access.log';
$rows = [];
foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$time, $method, $route, $status, $ms] = array_pad(explode("\t", $line), 5, '');
    $rows[] = ['time' => $time, 'route' => "{$method} {$route}", 'status' => (int) $status, 'ms' => (float) $ms];
}
$n = count($rows);
$err = count(array_filter($rows, fn ($r) => $r['status'] >= 400));
$d = array_column($rows, 'ms'); sort($d);
$median = $n % 2 ? $d[intdiv($n, 2)] : ($d[$n / 2 - 1] + $d[$n / 2]) / 2;
printf("Число запросов: %d\nОшибочных ответов: %d\nДоля ошибочных: %.1f %%\nМедиана длительности: %.1f мс\n", $n, $err, $err / $n * 100, $median);
$byStatus = array_count_values(array_column($rows, 'status')); ksort($byStatus);
echo 'По кодам: ' . implode(', ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($byStatus), $byStatus)) . "\n";
if ($csv !== null) {
    $fh = fopen($csv, 'w');
    fputcsv($fh, ['время', 'маршрут', 'статус', 'длительность_мс'], ';', '"', '');
    foreach ($rows as $r) { fputcsv($fh, [$r['time'], $r['route'], $r['status'], $r['ms']], ';', '"', ''); }
    fclose($fh);
    echo "CSV: {$csv}\n";
}
