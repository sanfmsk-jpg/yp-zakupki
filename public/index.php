<?php
declare(strict_types=1);

// Единая точка входа. Запуск: php -S 127.0.0.1:8080 -t public public/index.php
require dirname(__DIR__) . '/src/bootstrap.php';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (str_contains($path, '..') || str_contains($path, "\0")) {
    Http::abort(404, 'Страница не найдена'); // попытка выйти за пределы каталога public
}
$file = realpath(__DIR__ . $path);
if (PHP_SAPI === 'cli-server' && $path !== '/' && $file !== false && is_file($file)
    && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && !str_ends_with($file, '.php')) {
    return false; // статические файлы отдаёт встроенный сервер
}

// Журнал обращений для статистики: время, метод, обезличенный маршрут, код ответа, длительность (мс), число запросов к БД.
// Адреса клиентов, пользователи, параметры запроса и тела форм не записываются.
if (Config::get('ACCESS_LOG') !== '') {
    register_shutdown_function(function () use ($path): void {
        $route = preg_replace('#/\d+#', '/{id}', $path);
        $ms = (microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT']) * 1000;
        @file_put_contents(Config::get('ACCESS_LOG'), implode("\t", [date('c'), $_SERVER['REQUEST_METHOD'] ?? 'GET', $route,
            http_response_code() ?: 200, number_format($ms, 1, '.', ''), Db::$queries]) . "\n", FILE_APPEND | LOCK_EX);
    });
}
App::run($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
