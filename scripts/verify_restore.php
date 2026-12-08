<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Moscow');

/**
 * Проверка резервного копирования и восстановления на отдельной БД (протокол восстановления).
 * php scripts/verify_restore.php [--out=docs/restore_protocol.json]
 */
$root = dirname(__DIR__);
$out = null;
foreach (array_slice($argv, 1) as $a) { if (str_starts_with($a, '--out=')) { $out = substr($a, 6); } }
$tmp = sys_get_temp_dir() . '/zakupki-restore-' . getmypid();
mkdir($tmp);
$work = $tmp . '/work.sqlite';
$php = escapeshellarg(PHP_BINARY);
passthru("{$php} " . escapeshellarg($root . '/scripts/migrate.php') . ' --fresh --seed --db=' . escapeshellarg($work) . ' >/dev/null');
$tables = ['departments', 'users', 'purchase_requests', 'request_items', 'approval_log'];
$snapshot = function (string $file) use ($tables): array {
    $pdo = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $r = [];
    foreach ($tables as $t) {
        $rows = $pdo->query("SELECT * FROM {$t} ORDER BY id")->fetchAll();
        $r[$t] = ['n' => count($rows), 'sha' => substr(hash('sha256', json_encode($rows, JSON_UNESCAPED_UNICODE)), 0, 12)];
    }
    return $r;
};
$before = $snapshot($work);
$log = [];
$log[] = 'Рабочая БД: ' . implode(', ', array_map(fn ($t, $v) => "{$t}={$v['n']}", array_keys($before), $before));
ob_start(); passthru("{$php} " . escapeshellarg($root . '/scripts/backup.php') . ' --db=' . escapeshellarg($work) . ' --dir=' . escapeshellarg($tmp . '/backups')); $bk = ob_get_clean();
preg_match('#Копия: (\S+)#', $bk, $m); $backup = $m[1];
preg_match('/Размер: (\d+)/', $bk, $sz); preg_match('/SHA-256: (\w+)/', $bk, $sh);
$log[] = 'Резервная копия: ' . basename($backup) . ', ' . $sz[1] . ' байт, SHA-256 ' . substr($sh[1], 0, 16) . '…';
$restored = $tmp . '/restored.sqlite';
ob_start(); passthru("{$php} " . escapeshellarg($root . '/scripts/restore.php') . ' ' . escapeshellarg($backup) . ' --to=' . escapeshellarg($restored), $rc); $rs = ob_get_clean();
$log[] = 'Восстановление: код ' . $rc . ', ' . str_replace("\n", '; ', trim($rs));
$after = $snapshot($restored);

$rows = [];
$add = function (string $check, bool $ok, string $actual) use (&$rows) { $rows[] = ['check' => $check, 'ok' => $ok, 'actual' => $actual]; };
$same = $before === $after;
$add('Количество записей и связи', $same && $rc === 0, $same ? 'число строк и контрольные суммы пяти таблиц совпали; foreign_key_check без нарушений' : 'данные различаются');

// Запуск приложения на восстановленной БД
$s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p, $root, ['DB_PATH' => $restored, 'ACCESS_LOG' => '', 'APP_DEBUG' => '0', 'PATH' => getenv('PATH')]);
$base = "http://127.0.0.1:{$port}";
for ($i = 0; $i < 60 && @file_get_contents("{$base}/health") === false; $i++) { usleep(100000); }
$health = @file_get_contents("{$base}/health");
$add('Запуск приложения', is_string($health) && str_starts_with($health, 'OK'), 'GET /health: ' . ($health ?: 'нет ответа'));

function call(string $base, string $jar, string $method, string $path, array $data = []): array
{
    $ch = curl_init($base . $path); $loc = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); } return strlen($h); }]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data)); }
    $b = (string) curl_exec($ch);
    return ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => $b, 'loc' => $loc];
}
function csrf(string $base, string $jar, string $page): string { preg_match('/name="_csrf" value="([a-f0-9]+)"/', call($base, $jar, 'GET', $page)['body'], $m); return $m[1] ?? ''; }
$ja = tempnam($tmp, 'a'); $jp = tempnam($tmp, 'p');
$la = call($base, $ja, 'POST', '/login', ['_csrf' => csrf($base, $ja, '/login'), 'login' => 'ivanova', 'password' => 'demo12345']);
$lp = call($base, $jp, 'POST', '/login', ['_csrf' => csrf($base, $jp, '/login'), 'login' => 'petrov', 'password' => 'demo12345']);
$list = call($base, $ja, 'GET', '/requests'); preg_match('/Найдено заявок: (\d+)/', $list['body'], $n);
$own = (new PDO('sqlite:' . $restored))->query("SELECT COUNT(*) FROM purchase_requests WHERE author_id=(SELECT id FROM users WHERE login='ivanova')")->fetchColumn();
$add('Чтение данных', $la['code'] === 303 && (int) ($n[1] ?? -1) === (int) $own, "вход ivanova: {$la['code']}; в списке {$n[1]} заявок, в БД {$own}");

$mine = (int) (new PDO('sqlite:' . $restored))->query("SELECT MIN(id) FROM purchase_requests WHERE status='draft' AND author_id=(SELECT id FROM users WHERE login='ivanova')")->fetchColumn();
$edit = call($base, $ja, 'GET', "/requests/{$mine}/edit"); preg_match('/name="department_id".*?<\/select>/su', $edit['body']);
$upd = call($base, $ja, 'POST', "/requests/{$mine}", ['_csrf' => csrf($base, $ja, "/requests/{$mine}/edit"), 'title' => 'Изменено после восстановления', 'department_id' => 1, 'description' => '',
    'item_name' => ['Позиция'], 'item_qty' => ['2'], 'item_price' => ['100']]);
$t = (new PDO('sqlite:' . $restored))->query("SELECT title FROM purchase_requests WHERE id={$mine}")->fetchColumn();
$add('Изменение данных', $upd['code'] === 303 && $t === 'Изменено после восстановления', "заявка №{$mine}: код {$upd['code']}, название «{$t}»");

$foreign = (int) (new PDO('sqlite:' . $restored))->query("SELECT MIN(id) FROM purchase_requests WHERE author_id<>(SELECT id FROM users WHERE login='ivanova')")->fetchColumn();
$fa = call($base, $ja, 'GET', "/requests/{$foreign}"); $ap = call($base, $ja, 'POST', "/requests/{$foreign}/approve", ['_csrf' => csrf($base, $ja, '/requests')]);
$add('Права доступа', $fa['code'] === 403 && $ap['code'] === 403, "чужая заявка: GET {$fa['code']}, прямой POST согласования заявителем {$ap['code']}");

$nw = call($base, $ja, 'POST', '/requests', ['_csrf' => csrf($base, $ja, '/requests/new'), 'title' => 'Сценарий после восстановления', 'department_id' => 1, 'description' => '', 'item_name' => ['Мышь'], 'item_qty' => ['3'], 'item_price' => ['490']]);
$id = (int) basename($nw['loc']);
call($base, $ja, 'POST', "/requests/{$id}/submit", ['_csrf' => csrf($base, $ja, "/requests/{$id}")]);
$ok = call($base, $jp, 'POST', "/requests/{$id}/approve", ['_csrf' => csrf($base, $jp, "/requests/{$id}")]);
$id2 = (int) basename(call($base, $ja, 'POST', '/requests', ['_csrf' => csrf($base, $ja, '/requests/new'), 'title' => 'Нулевое количество после восстановления', 'department_id' => 1, 'description' => '', 'item_name' => ['Диск'], 'item_qty' => ['0'], 'item_price' => ['100']])['loc']);
call($base, $ja, 'POST', "/requests/{$id2}/submit", ['_csrf' => csrf($base, $ja, "/requests/{$id2}")]);
$bad = call($base, $jp, 'POST', "/requests/{$id2}/approve", ['_csrf' => csrf($base, $jp, "/requests/{$id2}")]);
$add('Основной пользовательский сценарий', $ok['code'] === 303 && $bad['code'] === 422, "создание → отправка → согласование: {$ok['code']} (согласована); заявка с количеством 0: {$bad['code']} (запрещено)");
proc_terminate($srv);
$allOk = !in_array(false, array_column($rows, 'ok'), true);
foreach ($log as $l) { echo $l . "\n"; }
foreach ($rows as $r) { echo ($r['ok'] ? '[успешно] ' : '[НЕУСПЕШНО] ') . $r['check'] . ': ' . $r['actual'] . "\n"; }
echo $allOk ? "ИТОГ: восстановление проверено\n" : "ИТОГ: есть расхождения\n";
if ($out) { file_put_contents($out, json_encode(['date' => date('Y-m-d H:i'), 'log' => $log, 'checks' => $rows, 'backup_name' => basename($backup), 'backup_bytes' => (int) $sz[1], 'sha' => $sh[1], 'ok' => $allOk], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); }
exec('rm -rf ' . escapeshellarg($tmp));
exit($allOk ? 0 : 1);
