<?php
declare(strict_types=1);

final class Http
{
    public static function redirect(string $to, int $code = 303): never
    {
        header('Location: ' . $to, true, $code);
        exit;
    }

    public static function abort(int $code, string $message): never
    {
        self::error($code, $message);
    }

    public static function error(int $code, string $title, ?Throwable $e = null): never
    {
        http_response_code($code);
        $detail = (Config::debug() && $e !== null) ? $e->getMessage() : '';
        View::render('error', ['code' => $code, 'heading' => $title, 'detail' => $detail], ['title' => $title, 'robots' => 'noindex,nofollow']);
        exit;
    }
}
