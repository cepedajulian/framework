<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

final class Db
{
    private static ?PDO $pdo = null;
    private static array $config = [];

    private function __construct() {}

    public static function configure(array $config): void
    {
        $defaults = self::defaults();
        if (array_diff_key($config, $defaults)) {
            throw new InvalidArgumentException('Unknown database configuration option.');
        }
        $config += $defaults;
        foreach (['host', 'database', 'charset', 'socket', 'collation'] as $key) {
            $value = $config[$key];
            if ($value !== null && (!is_string($value) || preg_match('/[;\x00-\x1f]/', $value))) {
                throw new InvalidArgumentException('Invalid database option: ' . $key);
            }
        }
        foreach (['username', 'password', 'ssl_ca', 'sql_mode'] as $key) {
            if ($config[$key] !== null && !is_string($config[$key])) {
                throw new InvalidArgumentException('Invalid database option: ' . $key);
            }
        }
        if (!is_int($config['port']) || $config['port'] < 1 || $config['port'] > 65535 || !is_int($config['timeout']) || $config['timeout'] < 1) {
            throw new InvalidArgumentException('Invalid database port or timeout.');
        }
        foreach (['emulate_prepares', 'persistent'] as $key) {
            if (!is_bool($config[$key])) {
                throw new InvalidArgumentException('Invalid database option: ' . $key);
            }
        }
        if (!is_string($config['charset']) || !preg_match('/^[a-zA-Z0-9_]+$/D', $config['charset'])) {
            throw new InvalidArgumentException('Invalid charset.');
        }
        self::disconnect();
        self::$config = $config;
    }

    private static function defaults(): array
    {
        return [
            'host' => defined('DatabaseServer') ? constant('DatabaseServer') : 'localhost',
            'port' => 3306,
            'database' => defined('Database') ? constant('Database') : null,
            'username' => defined('DatabaseUser') ? constant('DatabaseUser') : null,
            'password' => defined('DatabasePassword') ? constant('DatabasePassword') : null,
            'charset' => 'utf8mb4', 'collation' => null, 'socket' => null,
            'ssl_ca' => null, 'sql_mode' => 'TRADITIONAL', 'timeout' => 5,
            'emulate_prepares' => false, 'persistent' => false,
        ];
    }

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        if (!class_exists(PDO::class) || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('The PDO MySQL extension is required.');
        }
        $config = self::$config ?: self::defaults();
        if (!$config['database'] || !is_string($config['username']) || !is_string($config['password'])) {
            throw new RuntimeException('Database credentials are not configured.');
        }
        $dsn = $config['socket'] ? 'mysql:unix_socket=' . $config['socket'] : 'mysql:host=' . $config['host'] . ';port=' . $config['port'];
        $dsn .= ';dbname=' . $config['database'] . ';charset=' . $config['charset'];
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
            PDO::ATTR_EMULATE_PREPARES => $config['emulate_prepares'], PDO::ATTR_PERSISTENT => $config['persistent'], PDO::ATTR_TIMEOUT => $config['timeout']];
        if ($config['ssl_ca']) {
            if (!is_readable($config['ssl_ca'])) {
                throw new RuntimeException('Database CA certificate is not readable.');
            }
            foreach (['SSL_CA' => $config['ssl_ca'], 'SSL_VERIFY_SERVER_CERT' => true] as $name => $value) {
                $key = defined('Pdo\\Mysql::ATTR_' . $name) ? 'Pdo\\Mysql::ATTR_' . $name : 'PDO::MYSQL_ATTR_' . $name;
                $options[constant($key)] = $value;
            }
        }
        $pdo = new PDO($dsn, $config['username'], $config['password'], $options);
        foreach (['collation_connection' => $config['collation'], 'sql_mode' => $config['sql_mode']] as $name => $value) {
            if ($value !== null && ($name === 'sql_mode' || $value !== '')) {
                $stmt = $pdo->prepare('SET SESSION ' . $name . ' = ?');
                try {
                    $stmt->execute([$value]);
                } finally {
                    $stmt->closeCursor();
                }
            }
        }
        return self::$pdo = $pdo;
    }

    public static function disconnect(): void
    {
        if (self::inTransaction()) {
            throw new PDOException('Cannot disconnect during a transaction.');
        }
        self::$pdo = null;
    }

    public static function prepare(string $sql): PDOStatement
    {
        return self::connection()->prepare($sql);
    }

    public static function cursor(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::prepare($sql);
        try {
            $stmt->execute($params);
            return $stmt;
        } catch (Throwable $e) {
            $stmt->closeCursor();
            throw $e;
        }
    }

    public static function select(string $sql, array $params = [], int $mode = PDO::FETCH_OBJ): array
    {
        $stmt = self::cursor($sql, $params);
        try {
            return $stmt->fetchAll($mode);
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function first(string $sql, array $params = []): object|false
    {
        $stmt = self::cursor($sql, $params);
        try {
            return $stmt->fetch(PDO::FETCH_OBJ);
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $stmt = self::cursor($sql, $params);
        try {
            return $stmt->fetchColumn();
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function insert(string $sql, array $params = []): int
    {
        return self::update($sql, $params);
    }

    public static function update(string $sql, array $params = []): int
    {
        $stmt = self::cursor($sql, $params);
        try {
            return $stmt->rowCount();
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function delete(string $sql, array $params = []): int
    {
        return self::update($sql, $params);
    }

    private static function identifier(string $name): string
    {
        $parts = explode('.', $name);
        foreach ($parts as $part) {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $part)) {
                throw new InvalidArgumentException('Invalid SQL identifier.');
            }
        }
        return '`' . implode('`.`', $parts) . '`';
    }

    public static function find(string $table, mixed $parameter1, mixed $parameter2 = null): object|false
    {
        $column = func_num_args() === 2 ? 'id' : (string) $parameter1;
        $value = func_num_args() === 2 ? $parameter1 : $parameter2;
        $sql = 'SELECT * FROM ' . self::identifier($table) . ' WHERE ' . self::identifier($column);
        return $value === null ? self::first($sql . ' IS NULL LIMIT 1') : self::first($sql . ' = ? LIMIT 1', [$value]);
    }

    public static function query(string $strinsql, mixed $parameters = null): array|int
    {
        $stmt = self::cursor($strinsql, (array) $parameters);
        try {
            return $stmt->columnCount() > 0 ? $stmt->fetchAll(PDO::FETCH_OBJ) : $stmt->rowCount();
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function lastInsertId(?string $name = null): string|false
    {
        return self::connection()->lastInsertId($name);
    }

    public static function beginTransaction(): bool
    {
        if (self::inTransaction()) {
            throw new PDOException('Nested transactions are not supported.');
        }
        return self::connection()->beginTransaction();
    }

    public static function commit(): bool
    {
        return self::connection()->commit();
    }

    public static function rollBack(): bool
    {
        return self::connection()->rollBack();
    }

    public static function inTransaction(): bool
    {
        return self::$pdo !== null && self::$pdo->inTransaction();
    }

    public static function transaction(callable $operation): mixed
    {
        self::beginTransaction();
        try {
            $result = $operation();
            self::commit();
            return $result;
        } catch (Throwable $e) {
            if (self::inTransaction()) {
                self::rollBack();
            }
            throw $e;
        }
    }
}
