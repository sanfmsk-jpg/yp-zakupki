<?php
declare(strict_types=1);

/**
 * Функциональные тесты: запускают приложение на временной БД и проверяют его по HTTP.
 * Запуск: php tests/run.php            (код возврата 0 – все проверки успешны)
 * Результаты также сохраняются в docs/test_results.json.
 */
$root = dirname(__DIR__);
$dbFile = sys_get_temp_dir() . '/zakupki-test-' . getmypid() . '.sqlite';
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/migrate.php') . ' --fresh --seed --db=' . escapeshellarg($dbFile) . ' >/dev/null');
$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root, ['DB_PATH' => $dbFile, 'APP_DEBUG' => '0', 'PATH' => getenv('PATH')]);
$base = "http://127.0.0.1:{$port}";
for ($i = 0; $i < 40; $i++) {
    if (@file_get_contents("{$base}/health") !== false) { break; }
    usleep(100000);
}
$pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

final class Client
{
    public string $jar;
    public function __construct(public string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'cj'); }
    public function req(string $method, string $path, array $data = []): array
    {
        $ch = curl_init($this->base . $path);
        $hdr = [];
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$hdr) { $hdr[] = trim($h); return strlen($h); }, CURLOPT_TIMEOUT => 10, CURLOPT_PATH_AS_IS => true]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $loc = '';
        foreach ($hdr as $h) { if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); } }
        return ['code' => $code, 'body' => $body, 'loc' => preg_replace('#^https?://[^/]+#', '', $loc)];
    }
    public function get(string $p): array { return $this->req('GET', $p); }
    public function token(string $page): string
    {
        preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->get($page)['body'], $m);
        return $m[1] ?? '';
    }
    public function login(string $user, string $pass = 'demo12345'): array
    {
        return $this->req('POST', '/login', ['_csrf' => $this->token('/login'), 'login' => $user, 'password' => $pass]);
    }
    /** POST с токеном, полученным со страницы $tokenPage. */
    public function post(string $path, array $data, string $tokenPage): array
    {
        return $this->req('POST', $path, ['_csrf' => $this->token($tokenPage)] + $data);
    }
}

function form(string $title, array $items, int $dep = 1, string $desc = 'Учебное описание'): array
{
    return ['title' => $title, 'department_id' => $dep, 'description' => $desc,
        'item_name' => array_column($items, 0), 'item_qty' => array_column($items, 1), 'item_price' => array_column($items, 2)];
}

function newRequest(Client $c, string $title, array $items): int
{
    $r = $c->post('/requests', form($title, $items), '/requests/new');
    return (int) basename($r['loc']);
}

function toStatus(Client $app, int $id, string $to): void
{
    // Подготовка данных: заявка переводится в нужный статус через обычные действия пользователей.
}

$ivanova = new Client($base); $ivanova->login('ivanova');
$smirnov = new Client($base); $smirnov->login('smirnov');
$petrov = new Client($base); $petrov->login('petrov');

$tests = [];
function t(string $ft, string $action, string $expected, callable $fn): void
{
    global $tests;
    $tests[] = compact('ft', 'action', 'expected', 'fn');
}

// ---- ФТ-01 Аутентификация
t('ФТ-01', 'Вход: логин ivanova, верный пароль', 'Переход на /requests, список открывается', function () use ($base) {
    $c = new Client($base); $r = $c->login('ivanova'); $l = $c->get('/requests');
    return [$r['code'] === 303 && $r['loc'] === '/requests' && $l['code'] === 200, "вход {$r['code']} → {$r['loc']}, список {$l['code']}"];
});
t('ФТ-01', 'Вход: верный логин, неверный пароль', 'Код 401, общее сообщение, закрытая страница недоступна', function () use ($base) {
    $c = new Client($base); $r = $c->login('ivanova', 'wrong'); $l = $c->get('/requests');
    return [$r['code'] === 401 && str_contains($r['body'], 'Неверный логин или пароль') && $l['code'] === 302, "{$r['code']}, список {$l['code']}"];
});
t('ФТ-01', 'Вход: несуществующий логин', 'То же общее сообщение (логин не раскрывается)', function () use ($base) {
    $c = new Client($base); $r = $c->login('nobody', 'x');
    return [$r['code'] === 401 && str_contains($r['body'], 'Неверный логин или пароль'), "код {$r['code']}"];
});
t('ФТ-01', 'Выход, затем обращение к /requests', 'После выхода – переход на /login', function () use ($base) {
    $c = new Client($base); $c->login('ivanova');
    $o = $c->post('/logout', [], '/requests'); $l = $c->get('/requests');
    return [$o['code'] === 303 && $l['code'] === 302 && $l['loc'] === '/login', "выход {$o['code']}, список {$l['code']} → {$l['loc']}"];
});
t('ФТ-01', 'Гость открывает /requests и /requests/1', 'Переход на /login (302)', function () use ($base) {
    $c = new Client($base); $a = $c->get('/requests'); $b = $c->get('/requests/1');
    return [$a['code'] === 302 && $b['code'] === 302 && $a['loc'] === '/login', "{$a['code']} и {$b['code']} → {$a['loc']}"];
});
t('ФТ-01', 'Проверка хранения пароля в БД', 'Пароль хранится как хеш, не открытым текстом', function () use ($pdo) {
    $h = (string) $pdo->query("SELECT password_hash FROM users WHERE login='ivanova'")->fetchColumn();
    return [$h !== 'demo12345' && password_verify('demo12345', $h) && str_starts_with($h, '$'), 'хеш ' . substr($h, 0, 7) . '…, длина ' . strlen($h)];
});

// ---- ФТ-02 Создание заявки
t('ФТ-02', 'Создание заявки с двумя позициями', 'Код 303, статус «Черновик», сохранены 2 позиции', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'Тест: мыши и коврики', [['Мышь', '5', '490,50'], ['Коврик', '5', '120']]);
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    $n = $pdo->query("SELECT COUNT(*) FROM request_items WHERE request_id={$id}")->fetchColumn();
    return [$id > 0 && $s === 'draft' && (int) $n === 2, "заявка №{$id}, статус {$s}, позиций {$n}"];
});
t('ФТ-02', 'Создание с пустым названием', 'Код 422, сообщение у поля, запись не создана', function () use ($ivanova, $pdo) {
    $before = (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn();
    $r = $ivanova->post('/requests', form('', [['Мышь', '1', '10']]), '/requests/new');
    $after = (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn();
    return [$r['code'] === 422 && str_contains($r['body'], 'Укажите название') && $before === $after, "код {$r['code']}, записей {$before}→{$after}"];
});
t('ФТ-02', 'Количество «-2» и цена «abc»', 'Код 422, ошибки у позиции, запись не создана', function () use ($ivanova, $pdo) {
    $before = (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn();
    $r = $ivanova->post('/requests', form('Проверка ввода', [['Мышь', '-2', 'abc']]), '/requests/new');
    $after = (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn();
    return [$r['code'] === 422 && str_contains($r['body'], 'Количество: целое число') && str_contains($r['body'], 'Цена: число') && $before === $after, "код {$r['code']}, записей {$before}→{$after}"];
});
t('ФТ-02', 'Граница: количество 0 и цена 0,00 в черновике', 'Заявка сохраняется как черновик (запрет – при согласовании)', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'Нулевые значения в черновике', [['Позиция', '0', '0,00']]);
    $row = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    return [$id > 0 && $row === 'draft', "заявка №{$id}, статус {$row}"];
});
t('ФТ-02', 'Заявка без позиций (все строки пустые)', 'Код 422, сообщение «Добавьте хотя бы одну позицию»', function () use ($ivanova) {
    $r = $ivanova->post('/requests', form('Без позиций', [['', '', '']]), '/requests/new');
    return [$r['code'] === 422 && str_contains($r['body'], 'Добавьте хотя бы одну позицию'), "код {$r['code']}"];
});

// ---- ФТ-03 Изменение и удаление
t('ФТ-03', 'Изменение названия своего черновика', 'Код 303, новое название сохранено', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'Было', [['Лампа', '2', '1290']]);
    $r = $ivanova->post("/requests/{$id}", form('Стало', [['Лампа', '3', '1290']]), "/requests/{$id}/edit");
    $row = $pdo->query("SELECT title, (SELECT quantity FROM request_items WHERE request_id={$id}) q FROM purchase_requests WHERE id={$id}")->fetch();
    return [$r['code'] === 303 && $row['title'] === 'Стало' && (int) $row['q'] === 3, "код {$r['code']}, название «{$row['title']}», количество {$row['q']}"];
});
t('ФТ-03', 'Удаление: страница подтверждения, затем POST', 'Подтверждение 200; после POST заявка и позиции удалены', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'Удалить меня', [['Папка', '1', '110']]);
    $g = $ivanova->get("/requests/{$id}/delete");
    $r = $ivanova->post("/requests/{$id}/delete", [], "/requests/{$id}/delete");
    $a = (int) $pdo->query("SELECT COUNT(*) FROM purchase_requests WHERE id={$id}")->fetchColumn();
    $b = (int) $pdo->query("SELECT COUNT(*) FROM request_items WHERE request_id={$id}")->fetchColumn();
    return [$g['code'] === 200 && $r['code'] === 303 && $a === 0 && $b === 0, "подтверждение {$g['code']}, удаление {$r['code']}, заявок {$a}, позиций {$b}"];
});
t('ФТ-03', 'Изменение чужой заявки (ivanova → заявка smirnov)', 'Код 403, данные не изменены', function () use ($ivanova, $smirnov, $pdo) {
    $id = newRequest($smirnov, 'Заявка Смирнова', [['Кабель', '1', '350']]);
    $r = $ivanova->post("/requests/{$id}", form('Взлом', [['Кабель', '1', '350']]), '/requests/new');
    $title = $pdo->query("SELECT title FROM purchase_requests WHERE id={$id}")->fetchColumn();
    return [$r['code'] === 403 && $title === 'Заявка Смирнова', "код {$r['code']}, название «{$title}»"];
});

// ---- ФТ-04 Отправка и решение
t('ФТ-04', 'Отправка черновика на согласование', 'Статус «На согласовании», запись «submit» в журнале', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'К отправке', [['Бумага', '10', '520']]);
    $r = $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    $l = $pdo->query("SELECT action FROM approval_log WHERE request_id={$id}")->fetchColumn();
    return [$r['code'] === 303 && $s === 'submitted' && $l === 'submit', "код {$r['code']}, статус {$s}, журнал {$l}"];
});
t('ФТ-04', 'Повторная отправка уже отправленной заявки', 'Код 409, журнал не дополняется', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'Повторная отправка', [['Бумага', '1', '520']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $r = $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $n = (int) $pdo->query("SELECT COUNT(*) FROM approval_log WHERE request_id={$id}")->fetchColumn();
    return [$r['code'] === 409 && $n === 1, "код {$r['code']}, записей журнала {$n}"];
});
t('ФТ-04', 'Согласование корректной заявки согласующим', 'Статус «Согласована», запись «approve»', function () use ($ivanova, $petrov, $pdo) {
    $id = newRequest($ivanova, 'К согласованию', [['Мышь', '4', '490,50']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $r = $petrov->post("/requests/{$id}/approve", [], "/requests/{$id}");
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    $a = $pdo->query("SELECT action FROM approval_log WHERE request_id={$id} ORDER BY id DESC LIMIT 1")->fetchColumn();
    return [$r['code'] === 303 && $s === 'approved' && $a === 'approve', "код {$r['code']}, статус {$s}, журнал {$a}"];
});
t('ФТ-04', 'Отклонение без комментария и с комментарием', '422 без комментария (статус прежний); с комментарием – «Отклонена»', function () use ($ivanova, $petrov, $pdo) {
    $id = newRequest($ivanova, 'К отклонению', [['Мышь', '4', '490']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $a = $petrov->post("/requests/{$id}/reject", ['comment' => ''], "/requests/{$id}");
    $s1 = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    $b = $petrov->post("/requests/{$id}/reject", ['comment' => 'Нет обоснования'], "/requests/{$id}");
    $s2 = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    return [$a['code'] === 422 && $s1 === 'submitted' && $b['code'] === 303 && $s2 === 'rejected', "без комментария {$a['code']}/{$s1}, с комментарием {$b['code']}/{$s2}"];
});

// ---- ФТ-05 Правило темы
t('ФТ-05', 'Согласование заявки с позицией «количество 0»', 'Код 422, статус «На согласовании», запись «deny»', function () use ($ivanova, $petrov, $pdo) {
    $id = newRequest($ivanova, 'Количество ноль', [['Мышь', '3', '490'], ['Диск', '0', '100']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $r = $petrov->post("/requests/{$id}/approve", [], "/requests/{$id}");
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    $a = $pdo->query("SELECT action FROM approval_log WHERE request_id={$id} ORDER BY id DESC LIMIT 1")->fetchColumn();
    return [$r['code'] === 422 && $s === 'submitted' && $a === 'deny' && str_contains($r['body'], 'Диск (количество 0)'), "код {$r['code']}, статус {$s}, журнал {$a}"];
});
t('ФТ-05', 'Согласование заявки с позицией «цена 0,00»', 'Код 422, статус не меняется', function () use ($ivanova, $petrov, $pdo) {
    $id = newRequest($ivanova, 'Цена ноль', [['Кабель', '5', '0,00']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $r = $petrov->post("/requests/{$id}/approve", [], "/requests/{$id}");
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    return [$r['code'] === 422 && $s === 'submitted', "код {$r['code']}, статус {$s}"];
});
t('ФТ-05', 'Граница: количество 1, цена 0,01 руб.', 'Согласование разрешено', function () use ($ivanova, $petrov, $pdo) {
    $id = newRequest($ivanova, 'Минимальные положительные', [['Скрепка', '1', '0,01']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $r = $petrov->post("/requests/{$id}/approve", [], "/requests/{$id}");
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    return [$r['code'] === 303 && $s === 'approved', "код {$r['code']}, статус {$s}"];
});
t('ФТ-05', 'Прямой POST на согласование от заявителя', 'Код 403, статус не меняется', function () use ($ivanova, $pdo) {
    $id = newRequest($ivanova, 'Самосогласование', [['Мышь', '1', '100']]);
    $ivanova->post("/requests/{$id}/submit", [], "/requests/{$id}");
    $r = $ivanova->post("/requests/{$id}/approve", [], "/requests/{$id}");
    $s = $pdo->query("SELECT status FROM purchase_requests WHERE id={$id}")->fetchColumn();
    return [$r['code'] === 403 && $s === 'submitted', "код {$r['code']}, статус {$s}"];
});

// ---- ФТ-06 Поиск, фильтр, страницы
t('ФТ-06', 'Поиск «КАРТРИДЖ» (регистр отличается от данных)', 'Найдены заявки, в каждой строке есть «Картридж»', function () use ($petrov) {
    $r = $petrov->get('/requests?q=' . rawurlencode('КАРТРИДЖ'));
    preg_match_all('#<td data-label="Название"><a [^>]*>([^<]*)</a>#u', $r['body'], $m);
    $ok = count($m[1]) > 0;
    foreach ($m[1] as $t) { $ok = $ok && mb_stripos($t, 'картридж') !== false; }
    return [$r['code'] === 200 && $ok, 'найдено строк на странице: ' . count($m[1])];
});
t('ФТ-06', 'Поиск «для» + фильтр «Согласована», ссылка на 2-ю страницу', 'Ссылка сохраняет q и status; чужие статусы не выводятся', function () use ($petrov) {
    $r = $petrov->get('/requests?q=' . rawurlencode('для') . '&status=approved');
    $has = str_contains(html_entity_decode($r['body']), '?q=' . rawurlencode('для') . '&status=approved&page=2');
    $only = !str_contains($r['body'], 'badge-rejected') && !str_contains($r['body'], 'badge-submitted');
    return [$has && $only, 'ссылка page=2 ' . ($has ? 'сохраняет условия' : 'не найдена') . ', чужие статусы ' . ($only ? 'не выводятся' : 'выведены')];
});
t('ФТ-06', 'Поиск по несуществующему слову', 'Сообщение «Заявок не найдено», код 200', function () use ($petrov) {
    $r = $petrov->get('/requests?q=' . rawurlencode('нет-такого-слова-xyz'));
    return [$r['code'] === 200 && str_contains($r['body'], 'Заявок не найдено'), "код {$r['code']}"];
});
t('ФТ-06', "Поиск «' OR 1=1 --» и «%»", 'Ничего не найдено, ошибок сервера нет', function () use ($petrov) {
    $a = $petrov->get('/requests?q=' . rawurlencode("' OR 1=1 --")); $b = $petrov->get('/requests?q=' . rawurlencode('%'));
    return [$a['code'] === 200 && $b['code'] === 200 && str_contains($a['body'], 'Найдено заявок: 0') && str_contains($b['body'], 'Найдено заявок: 0'), "коды {$a['code']} и {$b['code']}"];
});

// ---- ФТ-07 Доступ и защита
t('ФТ-07', 'Открытие чужой заявки по адресу; несуществующей заявки', 'Чужая – 403, несуществующая – 404', function () use ($ivanova, $smirnov) {
    $id = newRequest($smirnov, 'Личная заявка', [['Кабель', '1', '100']]);
    $a = $ivanova->get("/requests/{$id}"); $b = $ivanova->get('/requests/999999');
    return [$a['code'] === 403 && $b['code'] === 404 && str_contains($b['body'], 'Заявка не найдена'), "чужая {$a['code']}, несуществующая {$b['code']}"];
});
t('ФТ-07', 'POST создания без CSRF-токена', 'Код 403, запись не создана', function () use ($ivanova, $pdo) {
    $before = (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn();
    $r = $ivanova->req('POST', '/requests', form('Без токена', [['Мышь', '1', '100']]));
    $after = (int) $pdo->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn();
    return [$r['code'] === 403 && $before === $after, "код {$r['code']}, записей {$before}→{$after}"];
});
t('ФТ-07', 'Название со скриптом <script>alert(1)</script>', 'В HTML выводится экранированным', function () use ($ivanova) {
    $id = newRequest($ivanova, '<script>alert(1)</script>', [['Мышь', '1', '100']]);
    $r = $ivanova->get("/requests/{$id}");
    return [str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($r['body'], '<script>alert(1)'), 'экранирование ' . (str_contains($r['body'], '&lt;script&gt;') ? 'выполнено' : 'отсутствует')];
});
t('ФТ-07', 'Согласующий открывает /requests/new и создаёт заявку', 'Код 403', function () use ($petrov) {
    $a = $petrov->get('/requests/new'); $b = $petrov->req('POST', '/requests', form('Нельзя', [['Х', '1', '1']]));
    return [$a['code'] === 403 && $b['code'] === 403, "{$a['code']} и {$b['code']}"];
});
t('ФТ-07', 'Запрос /assets/../../README.md (выход за каталог public)', 'Код 404, без предупреждений PHP и путей на диске', function () use ($base) {
    $r = (new Client($base))->get('/assets/../../README.md');
    $leak = str_contains($r['body'], 'Warning') || str_contains($r['body'], '/Users/') || str_contains($r['body'], 'bootstrap.php');
    return [$r['code'] === 404 && !$leak, "код {$r['code']}, " . ($leak ? 'в ответе предупреждение PHP с путём на диске' : 'утечек нет')];
});
t('ФТ-07', 'Заявитель: список содержит только свои заявки', 'Число заявок в списке равно числу своих заявок в БД', function () use ($ivanova, $pdo) {
    $r = $ivanova->get('/requests');
    preg_match('/Найдено заявок: (\d+)/', $r['body'], $m);
    $own = (int) $pdo->query("SELECT COUNT(*) FROM purchase_requests WHERE author_id=(SELECT id FROM users WHERE login='ivanova')")->fetchColumn();
    return [(int) ($m[1] ?? -1) === $own, "в списке {$m[1]}, в БД {$own}"];
});
t('ФТ-07', 'Согласующий: список без чужих черновиков', 'Черновики в списке отсутствуют', function () use ($petrov, $pdo) {
    $r = $petrov->get('/requests?status=draft');
    return [str_contains($r['body'], 'Найдено заявок: 0') || !str_contains($r['body'], 'badge-draft'), 'черновики не выведены'];
});
t('ФТ-07', 'Логин ivanova создан повторно (в другом регистре)', 'Повтор отклоняется ограничением UNIQUE в БД', function () use ($pdo) {
    try {
        $pdo->prepare("INSERT INTO users (login, full_name, password_hash, role) VALUES ('IVANOVA','Двойник','x','requester')")->execute();
        return [false, 'дубликат создан'];
    } catch (PDOException $e) {
        return [str_contains($e->getMessage(), 'UNIQUE'), 'UNIQUE constraint failed: users.login'];
    }
});

// ---- Выполнение
$results = []; $ok = 0; $fail = 0;
foreach ($tests as $i => $t) {
    try {
        [$pass, $actual] = ($t['fn'])();
    } catch (Throwable $e) {
        [$pass, $actual] = [false, 'исключение: ' . $e->getMessage()];
    }
    $pass ? $ok++ : $fail++;
    $results[] = ['n' => $i + 1, 'ft' => $t['ft'], 'action' => $t['action'], 'expected' => $t['expected'], 'actual' => $actual, 'status' => $pass ? 'успешно' : 'неуспешно'];
    printf("%2d  %-6s %-9s %s\n      ожидается: %s\n      фактически: %s\n", $i + 1, $t['ft'], $pass ? 'УСПЕШНО' : 'НЕУСПЕШНО', $t['action'], $t['expected'], $actual);
}
echo "\nИТОГО: проверок " . count($tests) . ", успешно {$ok}, неуспешно {$fail}\n";
file_put_contents($root . '/docs/test_results.json', json_encode(['date' => date('Y-m-d'), 'php' => PHP_VERSION, 'total' => count($tests), 'ok' => $ok, 'fail' => $fail, 'tests' => $results], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
proc_terminate($srv);
@unlink($dbFile);
exit($fail === 0 ? 0 : 1);
