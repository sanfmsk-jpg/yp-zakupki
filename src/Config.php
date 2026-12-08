<?php
declare(strict_types=1);

/** Конфигурация из .env и переменных окружения; значений по умолчанию достаточно для учебного запуска. */
final class Config
{
    private static array $v = [];

    public static function load(string $root): void
    {
        $v = ['DB_PATH' => 'storage/zakupki.sqlite', 'APP_DEBUG' => '0', 'APP_URL' => 'http://127.0.0.1:8080', 'PER_PAGE' => '10', 'ACCESS_LOG' => 'storage/access.log'];
        if (is_file($root . '/.env')) {
            foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if ($line[0] !== '#' && str_contains($line, '=')) {
                    [$k, $val] = explode('=', $line, 2);
                    $v[trim($k)] = trim($val);
                }
            }
        }
        foreach (array_keys($v) as $k) {
            $env = getenv($k);
            if ($env !== false) {
                $v[$k] = $env;
            }
        }
        if ($v['DB_PATH'][0] !== '/') {
            $v['DB_PATH'] = $root . '/' . $v['DB_PATH'];
        }
        if ($v['ACCESS_LOG'] !== '' && $v['ACCESS_LOG'][0] !== '/') {
            $v['ACCESS_LOG'] = $root . '/' . $v['ACCESS_LOG'];
        }
        self::$v = $v;
    }

    public static function get(string $key): string
    {
        return self::$v[$key] ?? '';
    }

    public static function debug(): bool
    {
        return self::get('APP_DEBUG') === '1';
    }
}
