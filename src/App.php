<?php
declare(strict_types=1);

/** Маршрутизация и обработчики страниц. */
final class App
{
    public static function run(string $method, string $path): void
    {
        $routes = [
            ['GET', '#^/$#', [self::class, 'home']],
            ['GET', '#^/about$#', [self::class, 'about']],
            ['GET', '#^/health$#', [self::class, 'health']],
            ['GET', '#^/robots\.txt$#', [self::class, 'robots']],
            ['GET', '#^/sitemap\.xml$#', [self::class, 'sitemap']],
            ['GET', '#^/login$#', [self::class, 'loginForm']],
            ['POST', '#^/login$#', [self::class, 'login']],
            ['POST', '#^/logout$#', [self::class, 'logout']],
            ['GET', '#^/requests$#', [self::class, 'index']],
            ['GET', '#^/requests/new$#', [self::class, 'create']],
            ['POST', '#^/requests$#', [self::class, 'store']],
            ['GET', '#^/requests/(\d+)$#', [self::class, 'show']],
            ['GET', '#^/requests/(\d+)/edit$#', [self::class, 'edit']],
            ['POST', '#^/requests/(\d+)$#', [self::class, 'update']],
            ['POST', '#^/requests/(\d+)/submit$#', [self::class, 'submit']],
            ['POST', '#^/requests/(\d+)/approve$#', [self::class, 'approve']],
            ['POST', '#^/requests/(\d+)/reject$#', [self::class, 'reject']],
            ['GET', '#^/requests/(\d+)/delete$#', [self::class, 'confirmDelete']],
            ['POST', '#^/requests/(\d+)/delete$#', [self::class, 'destroy']],
        ];
        $pathMatched = false;
        foreach ($routes as [$m, $re, $handler]) {
            if (preg_match($re, $path, $mm)) {
                $pathMatched = true;
                if ($m === $method) {
                    if (str_starts_with($path, '/requests')) {
                        Auth::require(); // все страницы заявок закрыты для гостей
                    }
                    $handler(...array_map('intval', array_slice($mm, 1)));
                    return;
                }
            }
        }
        Http::abort($pathMatched ? 405 : 404, $pathMatched ? 'Метод не поддерживается' : 'Страница не найдена');
    }

    public static function home(): void
    {
        View::render('home', [], [
            'title' => 'Согласование учебных закупок – учебное веб-приложение колледжа',
            'description' => 'Учебное веб-приложение: заявки на закупки материалов и оборудования для занятий, согласование и журнал решений.',
        ]);
    }

    public static function about(): void
    {
        View::render('about', [], [
            'title' => 'О проекте: как согласуются учебные закупки',
            'description' => 'Роли, статусы заявок и правило согласования: количество и условная цена каждой позиции должны быть положительными.',
        ]);
    }

    /** Правила индексации: публичные страницы открыты, закрытые разделы исключены. */
    public static function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nAllow: /\nDisallow: /requests\nDisallow: /login\nDisallow: /logout\n\nSitemap: " . rtrim(Config::get('APP_URL'), '/') . "/sitemap.xml\n";
    }

    /** Карта сайта: только публичные страницы. */
    public static function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $base = rtrim(Config::get('APP_URL'), '/');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (['/' => 'home', '/about' => 'about'] as $path => $view) {
            echo '  <url><loc>' . e($base . $path) . '</loc><lastmod>' . date('Y-m-d', (int) filemtime(ROOT . "/src/views/{$view}.php")) . '</lastmod></url>' . "\n";
        }
        echo "</urlset>\n";
    }

    public static function health(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'OK zakupki, PHP ' . PHP_VERSION;
    }

    public static function loginForm(): void
    {
        if (Auth::user() !== null) {
            Http::redirect('/requests');
        }
        View::render('login', ['error' => null, 'login' => ''], ['title' => 'Вход', 'robots' => 'noindex,nofollow']);
    }

    public static function login(): void
    {
        Csrf::check();
        $login = (string) ($_POST['login'] ?? '');
        if (Auth::attempt($login, (string) ($_POST['password'] ?? ''))) {
            $next = (string) ($_SESSION['next'] ?? '/requests');
            unset($_SESSION['next']);
            Http::redirect(preg_match('#^/requests(/\d+)?$#', $next) ? $next : '/requests');
        }
        http_response_code(401);
        View::render('login', ['error' => 'Неверный логин или пароль', 'login' => $login], ['title' => 'Вход', 'robots' => 'noindex,nofollow']);
    }

    public static function logout(): void
    {
        Csrf::check();
        Auth::logout();
        Http::redirect('/');
    }

    public static function index(): void
    {
        $per = max(1, (int) Config::get('PER_PAGE'));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $status = (string) ($_GET['status'] ?? '');
        $f = ['q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100), 'status' => isset(View::STATUS[$status]) ? $status : ''];
        $data = Requests::page(Auth::user(), $f, $page, $per);
        $pages = max(1, (int) ceil($data['total'] / $per));
        $page = min($page, $pages);
        $query = http_build_query(array_filter($f, fn ($v) => $v !== ''));
        View::render('requests/list', $data + ['page' => $page, 'pages' => $pages, 'f' => $f, 'query' => $query, 'user' => Auth::user()],
            ['title' => 'Заявки на закупку', 'robots' => 'noindex,nofollow']);
    }

    public static function show(int $id): void
    {
        self::showPage(self::visible($id));
    }

    /** Заявка, доступная текущему пользователю: 404 для несуществующей, 403 для чужой. */
    private static function visible(int $id): array
    {
        $r = Requests::find($id);
        if ($r === null) {
            Http::abort(404, 'Заявка не найдена');
        }
        if (!Requests::canView($r, Auth::user())) {
            Http::abort(403, 'Это чужая заявка: доступ запрещён');
        }
        return $r;
    }

    private static function showPage(array $r, array $extra = [], int $code = 200): void
    {
        $u = Auth::user();
        http_response_code($code);
        View::render('requests/show', $extra + ['r' => $r, 'canEdit' => Requests::canEdit($r, $u), 'user' => $u,
            'canDecide' => $u['role'] === 'approver' && $r['status'] === 'submitted', 'error' => null, 'commentError' => null],
            ['title' => 'Заявка № ' . $r['id'], 'robots' => 'noindex,nofollow']);
    }

    public static function submit(int $id): void
    {
        $u = Auth::requireRole('requester');
        Csrf::check();
        $r = self::visible($id);
        if ((int) $r['author_id'] !== (int) $u['id']) {
            Http::abort(403, 'Отправить можно только свою заявку');
        }
        if (!Approval::submit($id, (int) $u['id'])) {
            Http::abort(409, 'Заявку нельзя отправить: она уже на согласовании или решена');
        }
        Csrf::flash('Заявка отправлена на согласование');
        Http::redirect('/requests/' . $id);
    }

    public static function approve(int $id): void
    {
        $u = Auth::requireRole('approver');
        Csrf::check();
        $r = self::visible($id);
        $res = Approval::approve($id, (int) $u['id']);
        if (!$res['ok']) {
            self::showPage(Requests::find($id), ['error' => $res['message'], 'ruleCheck' => $res['check'] ?? null], $res['code']);
            return;
        }
        Csrf::flash('Заявка согласована');
        Http::redirect('/requests/' . $id);
    }

    public static function reject(int $id): void
    {
        $u = Auth::requireRole('approver');
        Csrf::check();
        $r = self::visible($id);
        $comment = trim((string) ($_POST['comment'] ?? ''));
        if ($comment === '' || mb_strlen($comment) > 500) {
            self::showPage($r, ['commentError' => 'Укажите комментарий к отклонению (до 500 символов)'], 422);
            return;
        }
        $res = Approval::reject($id, (int) $u['id'], $comment);
        if (!$res['ok']) {
            self::showPage(Requests::find($id), ['error' => $res['message']], $res['code']);
            return;
        }
        Csrf::flash('Заявка отклонена');
        Http::redirect('/requests/' . $id);
    }

    private static function mine(int $id): array
    {
        $r = Requests::find($id);
        if ($r === null) {
            Http::abort(404, 'Заявка не найдена');
        }
        if (!Requests::canEdit($r, Auth::user())) {
            Http::abort(403, 'Изменять и удалять можно только свои заявки в статусах «Черновик» и «Отклонена»');
        }
        return $r;
    }

    private static function formView(string $heading, string $action, array $form, array $errors): void
    {
        View::render('requests/form', ['heading' => $heading, 'action' => $action, 'form' => $form, 'errors' => $errors,
            'departments' => Requests::departments()], ['title' => $heading, 'robots' => 'noindex,nofollow']);
    }

    public static function create(): void
    {
        Auth::requireRole('requester');
        $dep = (int) (Auth::user()['department_id'] ?? 0);
        self::formView('Новая заявка', '/requests', ['title' => '', 'description' => '', 'department_id' => $dep, 'items' => []], []);
    }

    public static function store(): void
    {
        Auth::requireRole('requester');
        Csrf::check();
        [$data, $errors] = Requests::validate($_POST);
        if ($errors) {
            http_response_code(422);
            self::formView('Новая заявка', '/requests', $data, $errors);
            return;
        }
        $id = Requests::create($data, (int) Auth::user()['id']);
        Csrf::flash('Заявка создана как черновик');
        Http::redirect('/requests/' . $id);
    }

    public static function edit(int $id): void
    {
        $r = self::mine($id);
        $items = array_map(fn ($i) => ['name' => $i['name'], 'qty_raw' => (string) $i['quantity'],
            'price_raw' => number_format($i['unit_price_kop'] / 100, 2, ',', ''), 'errors' => []], $r['items']);
        self::formView('Изменение заявки № ' . $id, '/requests/' . $id,
            ['title' => $r['title'], 'description' => $r['description'], 'department_id' => $r['department_id'], 'items' => $items], []);
    }

    public static function update(int $id): void
    {
        self::mine($id);
        Csrf::check();
        [$data, $errors] = Requests::validate($_POST);
        if ($errors) {
            http_response_code(422);
            self::formView('Изменение заявки № ' . $id, '/requests/' . $id, $data, $errors);
            return;
        }
        Requests::update($id, $data);
        Csrf::flash('Изменения сохранены');
        Http::redirect('/requests/' . $id);
    }

    public static function confirmDelete(int $id): void
    {
        $r = self::mine($id);
        View::render('requests/delete', ['r' => $r], ['title' => 'Удаление заявки', 'robots' => 'noindex,nofollow']);
    }

    public static function destroy(int $id): void
    {
        self::mine($id);
        Csrf::check();
        Requests::delete($id);
        Csrf::flash('Заявка № ' . $id . ' удалена вместе с позициями и журналом');
        Http::redirect('/requests');
    }
}
