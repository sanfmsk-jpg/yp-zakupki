<?php
declare(strict_types=1);

// Учебный сценарий работы с приложением (около 45 запросов) для журнала обращений.
// Запуск: php scripts/scenario.php  – поднимает временный сервер на временной БД и пишет журнал в указанный файл.
$root = dirname(__DIR__);
$log = $argv[1] ?? $root . '/storage/access.log';
@unlink($log);
$db = sys_get_temp_dir() . '/zakupki-scenario-' . getmypid() . '.sqlite';
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/migrate.php') . ' --fresh --seed --db=' . escapeshellarg($db) . ' >/dev/null');
$s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p, $root, ['DB_PATH' => $db, 'ACCESS_LOG' => $log, 'PATH' => getenv('PATH')]);
$base = "http://127.0.0.1:{$port}";
for ($i = 0; $i < 40 && @file_get_contents("{$base}/health") === false; $i++) { usleep(100000); }
file_put_contents($log, ''); // проверочные обращения к /health при запуске в журнал не входят

function http(string $base, string $jar, string $method, string $path, array $data = []): string
{
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 10]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data)); }
    return (string) curl_exec($ch);
}
function tok(string $base, string $jar, string $page): string
{
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', http($base, $jar, 'GET', $page), $m);
    return $m[1] ?? '';
}
$g = tempnam(sys_get_temp_dir(), 'g'); $a = tempnam(sys_get_temp_dir(), 'a'); $b = tempnam(sys_get_temp_dir(), 'b');
foreach (['/', '/about', '/login', '/requests', '/nonexistent'] as $u) { http($base, $g, 'GET', $u); }                          // гость
http($base, $g, 'POST', '/login', ['_csrf' => tok($base, $g, '/login'), 'login' => 'ivanova', 'password' => 'wrong']);           // неудачный вход
http($base, $a, 'POST', '/login', ['_csrf' => tok($base, $a, '/login'), 'login' => 'ivanova', 'password' => 'demo12345']);      // заявитель
foreach (['/requests', '/requests?page=2', '/requests?q=%D0%BA%D0%B0%D1%80%D1%82%D1%80%D0%B8%D0%B4%D0%B6', '/requests?status=approved', '/requests?q=%D0%BD%D0%B5%D1%82%D1%82%D0%B0%D0%BA%D0%BE%D0%B3%D0%BE', '/requests/1', '/requests/2', '/requests/999999'] as $u) { http($base, $a, 'GET', $u); }
http($base, $a, 'GET', '/requests/new');
http($base, $a, 'POST', '/requests', ['_csrf' => tok($base, $a, '/requests/new'), 'title' => '', 'department_id' => 1, 'item_name' => ['x'], 'item_qty' => ['1'], 'item_price' => ['1']]);
$f = ['title' => 'Сценарий: клавиатуры', 'department_id' => 1, 'description' => 'Учебная', 'item_name' => ['Клавиатура'], 'item_qty' => ['5'], 'item_price' => ['890']];
http($base, $a, 'POST', '/requests', ['_csrf' => tok($base, $a, '/requests/new')] + $f);
$id = (int) preg_replace('/\D/', '', (string) trim(shell_exec('sqlite3 ' . escapeshellarg($db) . ' "select max(id) from purchase_requests"')));
http($base, $a, 'GET', "/requests/{$id}"); http($base, $a, 'GET', "/requests/{$id}/edit");
http($base, $a, 'POST', "/requests/{$id}/submit", ['_csrf' => tok($base, $a, "/requests/{$id}")]);
http($base, $a, 'POST', '/logout', ['_csrf' => tok($base, $a, '/requests')]);
http($base, $b, 'POST', '/login', ['_csrf' => tok($base, $b, '/login'), 'login' => 'petrov', 'password' => 'demo12345']);       // согласующий
foreach (['/requests', '/requests?status=submitted', "/requests/{$id}", '/requests/new'] as $u) { http($base, $b, 'GET', $u); }
http($base, $b, 'POST', "/requests/{$id}/approve", ['_csrf' => tok($base, $b, "/requests/{$id}")]);
$bad = trim(shell_exec('sqlite3 ' . escapeshellarg($db) . " \"select id from purchase_requests where status='submitted' and exists(select 1 from request_items where request_id=purchase_requests.id and (quantity<=0 or unit_price_kop<=0)) limit 1\""));
if ($bad !== '') { http($base, $b, 'POST', "/requests/{$bad}/approve", ['_csrf' => tok($base, $b, "/requests/{$bad}")]); }
http($base, $b, 'POST', "/requests/{$bad}/reject", ['_csrf' => tok($base, $b, "/requests/{$bad}"), 'comment' => 'Исправьте количество и цену']);
http($base, $b, 'GET', '/requests?page=3');
proc_terminate($srv); @unlink($db);
echo 'Журнал: ' . $log . ' (' . count(file($log)) . " записей)\n";
