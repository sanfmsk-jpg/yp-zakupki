<?php
declare(strict_types=1);

/**
 * Проверка SEO двух публичных страниц («/» и «/about»), закрытых разделов, sitemap.xml и robots.txt.
 * php scripts/seo_check.php --root=<каталог версии> --out=<файл.json>
 */
$o = [];
foreach (array_slice($argv, 1) as $a) { if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) { $o[$m[1]] = $m[2]; } }
$root = rtrim($o['root'] ?? dirname(__DIR__), '/');
$db = sys_get_temp_dir() . '/zakupki-seo-' . getmypid() . '.sqlite';
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/migrate.php') . ' --fresh --seed --db=' . escapeshellarg($db) . ' >/dev/null');
$s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p, $root, ['DB_PATH' => $db, 'ACCESS_LOG' => '', 'PATH' => getenv('PATH')]);
$base = "http://127.0.0.1:{$port}";
for ($i = 0; $i < 60 && @file_get_contents("{$base}/health") === false; $i++) { usleep(100000); }

function get(string $url): array
{
    $ch = curl_init($url); $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => function ($c, $x) use (&$h) { $h[] = trim($x); return strlen($x); }]);
    $b = (string) curl_exec($ch);
    return ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => $b, 'headers' => implode("\n", $h), 'size' => (int) curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD)];
}
$rows = [];
$add = function (string $page, string $item, bool $ok, string $detail) use (&$rows) { $rows[] = ['page' => $page, 'item' => $item, 'ok' => $ok, 'detail' => $detail]; };
$titles = [];
foreach (['/', '/about'] as $path) {
    $r = get($base . $path); $html = $r['body'];
    preg_match('#<title>(.*?)</title>#su', $html, $t); $title = html_entity_decode($t[1] ?? '');
    $titles[] = $title;
    $add($path, 'title (10–70 символов)', mb_strlen($title) >= 10 && mb_strlen($title) <= 70, mb_strlen($title) . ' симв.: ' . $title);
    preg_match('#<meta name="description" content="(.*?)">#su', $html, $d); $desc = html_entity_decode($d[1] ?? '');
    $add($path, 'description (50–170 символов)', mb_strlen($desc) >= 50 && mb_strlen($desc) <= 170, mb_strlen($desc) . ' симв.');
    $h1 = preg_match_all('#<h1[ >]#', $html); $h2 = preg_match_all('#<h2[ >]#', $html);
    $add($path, 'один h1 и подзаголовки h2', $h1 === 1 && $h2 >= 1, "h1: {$h1}, h2: {$h2}");
    $add($path, 'canonical', (bool) preg_match('#<link rel="canonical" href="[^"]+">#', $html), 'ссылка ' . (str_contains($html, 'rel="canonical"') ? 'есть' : 'отсутствует'));
    preg_match_all('#<img\b[^>]*>#', $html, $imgs); $noAlt = 0;
    foreach ($imgs[0] as $img) { if (!preg_match('#\balt="[^"]{5,}"#u', $img)) { $noAlt++; } }
    $add($path, 'alt у всех изображений', $noAlt === 0, count($imgs[0]) . ' изобр., без alt: ' . $noAlt);
    preg_match_all('#<a\b[^>]*href="(/[^"]*)"[^>]*>(.*?)</a>#su', $html, $links);
    $generic = array_filter($links[2], fn ($x) => in_array(mb_strtolower(trim(strip_tags($x))), ['', 'здесь', 'тут', 'ссылка', 'подробнее'], true));
    $add($path, 'внутренние ссылки с понятным текстом', count($links[0]) >= 3 && !$generic, count($links[0]) . ' ссылок, неинформативных: ' . count($generic));
    $add($path, 'og:title, og:description', str_contains($html, 'property="og:title"') && str_contains($html, 'property="og:description"'), str_contains($html, 'og:title') ? 'есть' : 'отсутствуют');
    $add($path, 'robots: индексация разрешена', !preg_match('#<meta name="robots" content="noindex#', $html), 'meta robots: ' . (preg_match('#name="robots" content="([^"]+)"#', $html, $rb) ? $rb[1] : '–'));
    if ($path === '/') {
        preg_match('#<img[^>]+src="([^"]+)"#', $html, $im);
        $img = get($base . ($im[1] ?? '/'));
        $add($path, 'вес изображения не более 100 КБ', $img['size'] <= 102400, round($img['size'] / 1024) . ' КБ');
    }
}
$add('/, /about', 'уникальные title', count(array_unique($titles)) === count($titles), 'различаются: ' . (count(array_unique($titles)) === 2 ? 'да' : 'нет'));
$login = get($base . '/login');
$add('/login', 'закрытый раздел: noindex (meta и заголовок)', str_contains($login['body'], 'noindex') && stripos($login['headers'], 'x-robots-tag: noindex') !== false, 'meta+X-Robots-Tag');
$robots = get($base . '/robots.txt');
$add('/robots.txt', 'файл есть, закрывает /requests и /login, указывает sitemap', $robots['code'] === 200 && str_contains($robots['body'], 'Disallow: /requests') && str_contains($robots['body'], 'Disallow: /login') && str_contains($robots['body'], 'Sitemap:'), 'HTTP ' . $robots['code']);
$sm = get($base . '/sitemap.xml');
$add('/sitemap.xml', 'файл есть и перечисляет публичные страницы', $sm['code'] === 200 && substr_count($sm['body'], '<loc>') >= 2 && !str_contains($sm['body'], '/requests'), 'HTTP ' . $sm['code'] . ', адресов: ' . substr_count($sm['body'], '<loc>'));
proc_terminate($srv); @unlink($db);
$ok = count(array_filter($rows, fn ($r) => $r['ok']));
foreach ($rows as $r) { printf("%-8s %-62s %s  %s\n", $r['ok'] ? 'ВЫПОЛНЕНО' : 'НЕТ', $r['page'] . ': ' . $r['item'], '', $r['detail']); }
echo "\nИтого выполнено: {$ok} из " . count($rows) . "\n";
if (isset($o['out'])) { file_put_contents($o['out'], json_encode(['ok' => $ok, 'total' => count($rows), 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); }
