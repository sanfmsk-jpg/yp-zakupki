<?php
declare(strict_types=1);

// Единая точка входа. Запуск: php -S 127.0.0.1:8080 -t public public/index.php
require dirname(__DIR__) . '/src/bootstrap.php';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
    return false; // статические файлы отдаёт встроенный сервер
}
App::run($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
