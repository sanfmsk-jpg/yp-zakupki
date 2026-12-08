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
            ['GET', '#^/requests$#', [self::class, 'index']],
            ['GET', '#^/requests/(\d+)$#', [self::class, 'show']],
        ];
        $pathMatched = false;
        foreach ($routes as [$m, $re, $handler]) {
            if (preg_match($re, $path, $mm)) {
                $pathMatched = true;
                if ($m === $method) {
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

    public static function index(): void
    {
        $per = max(1, (int) Config::get('PER_PAGE'));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $data = Requests::page($page, $per);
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
        View::render('requests/show', ['r' => $r], ['title' => 'Заявка № ' . $id, 'robots' => 'noindex,nofollow']);
    }
}
