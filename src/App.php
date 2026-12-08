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
            ['GET', '#^/login$#', [self::class, 'loginForm']],
            ['POST', '#^/login$#', [self::class, 'login']],
            ['POST', '#^/logout$#', [self::class, 'logout']],
            ['GET', '#^/requests$#', [self::class, 'index']],
            ['GET', '#^/requests/new$#', [self::class, 'create']],
            ['POST', '#^/requests$#', [self::class, 'store']],
            ['GET', '#^/requests/(\d+)$#', [self::class, 'show']],
            ['GET', '#^/requests/(\d+)/edit$#', [self::class, 'edit']],
            ['POST', '#^/requests/(\d+)$#', [self::class, 'update']],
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
        $data = Requests::page(Auth::user(), $page, $per);
        $pages = max(1, (int) ceil($data['total'] / $per));
        View::render('requests/list', $data + ['page' => $page, 'pages' => $pages],
            ['title' => 'Заявки на закупку', 'robots' => 'noindex,nofollow']);
    }

    public static function show(int $id): void
    {
        $r = Requests::find($id);
        if ($r === null) {
            Http::abort(404, 'Заявка не найдена');
        }
        if (!Requests::canView($r, Auth::user())) {
            Http::abort(403, 'Это чужая заявка: доступ запрещён');
        }
        View::render('requests/show', ['r' => $r, 'canEdit' => Requests::canEdit($r, Auth::user())], ['title' => 'Заявка № ' . $id, 'robots' => 'noindex,nofollow']);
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
