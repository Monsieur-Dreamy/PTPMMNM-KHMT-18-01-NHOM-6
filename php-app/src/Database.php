<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Quản lý kết nối PDO Singleton tới MySQL 8.4 (utf8mb4, tắt emulate prepares).
 */
final class Database
{
    private static ?PDO $instance = null;

    /** @var array<string, mixed>|null */
    private static ?array $config = null;

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function configure(array $config): void
    {
        self::$config = $config;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getAppConfig(): array
    {
        if (self::$config === null) {
            $configPath = dirname(__DIR__) . '/config.php';
            if (!is_file($configPath)) {
                $configPath = dirname(__DIR__) . '/config.example.php';
            }
            /** @var array<string, mixed> $loaded */
            $loaded = require $configPath;
            self::$config = $loaded;
        }
        return self::$config;
    }

    public static function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $appConfig = self::getAppConfig();
        /** @var array<string, mixed> $db */
        $db = $appConfig['db'] ?? [];

        $host = (string) ($db['host'] ?? '127.0.0.1');
        $port = (int) ($db['port'] ?? 3306);
        $name = (string) ($db['name'] ?? 'feedback_db');
        $user = (string) ($db['user'] ?? 'feedback_user');
        $pass = (string) ($db['pass'] ?? '123456');
        $charset = (string) ($db['charset'] ?? 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            self::$instance = new PDO(
                $dsn,
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            throw new RuntimeException(
                'Không thể kết nối CSDL MySQL (' . $host . ':' . $port . '/' . $name . '): ' . $e->getMessage(),
                0,
                $e
            );
        }

        return self::$instance;
    }
}
