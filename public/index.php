<?php
declare(strict_types=1);

// Заготовка точки входа (версия 0.1): используется для проверки запуска среды.
// Полноценный маршрутизатор будет добавлен в заданиях 4–7.

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/health') {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'OK zakupki skeleton, PHP ' . PHP_VERSION;
    exit;
}

header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html lang="ru"><meta charset="utf-8">'
   . '<title>Согласование учебных закупок</title>'
   . '<h1>Согласование учебных закупок</h1><p>Каркас проекта запущен.</p>';
