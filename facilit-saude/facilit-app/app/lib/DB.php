<?php
declare(strict_types=1);

/** Camada fina sobre PDO (MySQL em produção, SQLite para testes). */
final class DB
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;
        $c = config('db');
        if (($c['driver'] ?? 'mysql') === 'sqlite') {
            self::$pdo = new PDO('sqlite:' . $c['sqlite_path']);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['database']);
            self::$pdo = new PDO($dsn, $c['username'], $c['password'], [
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone = '" . date('P') . "'",
            ]);
        }
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        return self::$pdo;
    }

    public static function driver(): string
    {
        return config('db.driver', 'mysql');
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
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
        $r = self::run($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public static function value(string $sql, array $params = [])
    {
        $r = self::run($sql, $params)->fetchColumn();
        return $r === false ? null : $r;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table,
            implode(',', $cols), implode(',', array_map(fn($c) => ':' . $c, $cols)));
        self::run($sql, $data);
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $set = [];
        $params = [];
        foreach ($data as $k => $v) { $set[] = "$k = :set_$k"; $params["set_$k"] = $v; }
        $sql = "UPDATE $table SET " . implode(', ', $set) . " WHERE $where";
        return self::run($sql, array_merge($params, $whereParams))->rowCount();
    }

    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn(); // já dentro de uma transação: participa dela
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** GROUP_CONCAT compatível com MySQL e SQLite. */
    public static function groupConcat(string $col, string $sep = ', '): string
    {
        return self::driver() === 'sqlite' ? "GROUP_CONCAT($col, '$sep')" : "GROUP_CONCAT($col SEPARATOR '$sep')";
    }

    /** Expressão SQL que extrai a data (AAAA-MM-DD) de uma coluna DATETIME. */
    public static function dateOf(string $col): string
    {
        return self::driver() === 'sqlite' ? "substr($col, 1, 10)" : "DATE($col)";
    }

    /** Expressão SQL que extrai o mês (AAAA-MM). */
    public static function monthOf(string $col): string
    {
        return self::driver() === 'sqlite' ? "substr($col, 1, 7)" : "DATE_FORMAT($col, '%Y-%m')";
    }
}
