<?php
declare(strict_types=1);

/** Аутентификация (вход и выход по логину и паролю, пароли только в виде хешей) и проверки ролей. */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            Csrf::start();
            $id = (int) ($_SESSION['uid'] ?? 0);
            self::$user = $id > 0 ? Db::one('SELECT id, login, full_name, role, department_id FROM users WHERE id = ?', [$id]) : null;
        }
        return self::$user;
    }

    /** Возвращает пользователя при верных логине и пароле. Время ответа не зависит от существования логина. */
    public static function attempt(string $login, string $password): bool
    {
        $row = Db::one('SELECT id, password_hash FROM users WHERE login = ?', [trim($login)]);
        $hash = $row['password_hash'] ?? '$2y$12$usesomesillystringforsaltuQ9e1m0m8bq1h8nqk0v3l7xWcb8z5S';
        $ok = password_verify($password, $hash) && $row !== null;
        if (!$ok) {
            return false;
        }
        Csrf::start();
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $row['id'];
        self::$loaded = false;
        return true;
    }

    public static function logout(): void
    {
        Csrf::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'httponly' => true, 'samesite' => 'Lax']);
        }
        session_destroy();
        self::$loaded = false;
        self::$user = null;
    }

    /** Закрытые страницы: гостя перенаправляют на вход. */
    public static function require(): array
    {
        $u = self::user();
        if ($u === null) {
            Csrf::start();
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                $_SESSION['next'] = $_SERVER['REQUEST_URI'] ?? '/requests';
            }
            Http::redirect('/login', 302);
        }
        return $u;
    }

    public static function requireRole(string $role): array
    {
        $u = self::require();
        if ($u['role'] !== $role) {
            Http::abort(403, 'Недостаточно прав для этого действия');
        }
        return $u;
    }
}
