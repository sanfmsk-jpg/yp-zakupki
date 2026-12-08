<?php
declare(strict_types=1);

/**
 * Замеры страницы «Список заявок» согласующего (первая страница, 10 строк).
 * php scripts/bench.php --root=<каталог версии проекта> --db=<исходная БД> --label="До изменений" [--out=docs/bench_results.json]
 * БД копируется во временный файл и мигрируется кодом измеряемой версии, поэтому данные у всех версий одинаковы.
 * Выполняется 5 прогревочных запросов и 3 замера по 30 запросов; фиксируются медиана замера и число запросов к БД.
 */
$o = [];
foreach (array_slice($argv, 1) as $a) { if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) { $o[$m[1]] = $m[2]; } }
$root = rtrim($o['root'] ?? dirname(__DIR__), '/');
$src = $o['db'] ?? dirname(__DIR__) . '/storage/bench.sqlite';
$out = $o['out'] ?? dirname(__DIR__) . '/docs/bench_results.json';
$db = sys_get_temp_dir() . '/zakupki-bench-' . getmypid() . '.sqlite';
copy($src, $db);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/migrate.php') . ' --db=' . escapeshellarg($db) . ' >/dev/null');
$log = sys_get_temp_dir() . '/zakupki-bench-' . getmypid() . '.log';
$s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p, $root, ['DB_PATH' => $db, 'ACCESS_LOG' => $log, 'PATH' => getenv('PATH')]);
$base = "http://127.0.0.1:{$port}";
for ($i = 0; $i < 60 && @file_get_contents("{$base}/health") === false; $i++) { usleep(100000); }
$jar = tempnam(sys_get_temp_dir(), 'bj');
$fetch = function (string $path, ?array $post = null) use ($base, $jar): array {
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    return [$body, curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000, (int) curl_getinfo($ch, CURLINFO_HTTP_CODE)];
};
preg_match('/name="_csrf" value="([a-f0-9]+)"/', $fetch('/login')[0], $m);
$fetch('/login', ['_csrf' => $m[1], 'login' => 'petrov', 'password' => 'demo12345']);
$url = '/requests';
for ($i = 0; $i < 5; $i++) { $fetch($url); }
$median = function (array $a): float { sort($a); $n = count($a); return $n % 2 ? $a[intdiv($n, 2)] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2; };
$runs = [];
for ($k = 0; $k < 3; $k++) {
    $t = [];
    for ($i = 0; $i < 30; $i++) { [, $ms, $code] = $fetch($url); if ($code !== 200) { fwrite(STDERR, "код {$code}\n"); } $t[] = $ms; }
    $runs[] = round($median($t), 1);
}
$last = explode("\t", trim((string) shell_exec('tail -n 1 ' . escapeshellarg($log))));
$pdo = new PDO('sqlite:' . $db);
$size = (int) filesize($db);
$res = [
    'label' => $o['label'] ?? 'замер', 'commit' => trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --short HEAD 2>/dev/null')),
    'url' => $url . ' (согласующий, стр. 1, 10 строк)', 'runs_ms' => $runs, 'median_ms' => round($median($runs), 1), 'db_queries' => (int) ($last[5] ?? 0),
    'requests' => (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn(), 'items' => (int) $pdo->query('SELECT COUNT(*) FROM request_items')->fetchColumn(),
    'db_size_mb' => round($size / 1048576, 1), 'php' => PHP_VERSION, 'sqlite' => (string) $pdo->query('SELECT sqlite_version()')->fetchColumn(), 'os' => php_uname('s') . ' ' . php_uname('r'),
    'indexes' => (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND name LIKE 'idx_%'")->fetchColumn(),
];
proc_terminate($srv); @unlink($db); @unlink($log);
$all = is_file($out) ? json_decode((string) file_get_contents($out), true) : [];
$all[] = $res;
file_put_contents($out, json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo json_encode($res, JSON_UNESCAPED_UNICODE) . "\n";
