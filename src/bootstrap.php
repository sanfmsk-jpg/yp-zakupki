<?php
declare(strict_types=1);

defined('ROOT') || define('ROOT', dirname(__DIR__));
foreach (['Config', 'Db', 'Money', 'Csrf', 'Auth', 'Http', 'View', 'Requests', 'Approval', 'App'] as $class) {
    require_once ROOT . "/src/{$class}.php";
}
Config::load(ROOT);
date_default_timezone_set('Europe/Moscow');
// Предупреждения PHP не выводятся пользователю (в них бывают пути на диске); они пишутся в журнал.
ini_set('display_errors', Config::debug() ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/error.log');

// Любое необработанное исключение: подробности только в журнале, пользователю – общая страница без секретов.
set_exception_handler(function (Throwable $e): void {
    $line = date('c') . ' ' . get_class($e) . ' (' . $e->getCode() . ') ' . basename($e->getFile()) . ':' . $e->getLine();
    @file_put_contents(ROOT . '/storage/error.log', $line . "\n", FILE_APPEND);
    $unavailable = $e instanceof PDOException || $e instanceof RuntimeException;
    Http::error($unavailable ? 503 : 500, $unavailable ? 'Сервис временно недоступен' : 'Внутренняя ошибка', $e);
});
