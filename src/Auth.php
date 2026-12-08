<?php
declare(strict_types=1);

/**
 * Текущий пользователь.
 * Версия 0.5: вход ещё не реализован (задание 6), поэтому используется фиксированная учебная учётная запись.
 */
final class Auth
{
    public static function user(): ?array
    {
        static $u = false;
        if ($u === false) {
            $u = Db::one('SELECT id, login, full_name, role, department_id FROM users WHERE login = ?', ['ivanova']);
        }
        return $u;
    }
}
