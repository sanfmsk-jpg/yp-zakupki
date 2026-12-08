<?php
declare(strict_types=1);

/** Сессия и защита от подделки межсайтовых запросов: токен в каждой форме, проверка в каждом изменяющем запросе. */
final class Csrf
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name('zsid');
            session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
            ini_set('session.use_strict_mode', '1');
            session_start();
        }
    }

    public static function token(): string
    {
        self::start();
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    /** Прерывает запрос с кодом 403, если токен отсутствует или не совпадает. */
    public static function check(): void
    {
        self::start();
        $sent = (string) ($_POST['_csrf'] ?? '');
        if ($sent === '' || !hash_equals((string) ($_SESSION['csrf'] ?? ''), $sent)) {
            Http::abort(403, 'Недействительный токен формы. Откройте страницу заново');
        }
    }

    public static function flash(?string $msg = null): ?string
    {
        self::start();
        if ($msg !== null) {
            $_SESSION['flash'] = $msg;
            return null;
        }
        $m = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $m;
    }
}
