<?php
declare(strict_types=1);

/** Доступ к SQLite через PDO: только параметризованные запросы, внешние ключи включены. */
final class Db
{
    private static ?PDO $pdo = null;
    public static int $queries = 0;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $path = Config::get('DB_PATH');
            if (!is_file($path)) {
                throw new RuntimeException('База данных недоступна');
            }
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->sqliteCreateFunction('ulower', fn ($s) => mb_strtolower((string) $s), 1);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 3000');
            self::$pdo = $pdo;
        }
        return self::$pdo;
    }

    private static function run(string $sql, array $params): PDOStatement
    {
        self::$queries++;
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val(string $sql, array $params = []): mixed
    {
        $row = self::run($sql, $params)->fetch(PDO::FETCH_NUM);
        return $row === false ? null : $row[0];
    }

    public static function exec(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    public static function lastId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /** Выполняет функцию в транзакции; при исключении изменения откатываются. */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
