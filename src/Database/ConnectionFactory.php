<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class ConnectionFactory
{
    /**
     * @param array<string, mixed> $config
     */
    public static function create(array $config): Database
    {
        $driver = (string) ($config['driver'] ?? 'mysql');

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($driver === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string) $config['host'],
                (int) $config['port'],
                (string) $config['database']
            );

            return new Database(new PDO($dsn, (string) $config['username'], (string) $config['password'], $options));
        }

        if ($driver === 'sqlite') {
            $path = (string) $config['sqlite_database'];

            if ($path !== ':memory:' && !self::isAbsolutePath($path)) {
                $path = dirname(__DIR__, 2) . '/' . ltrim($path, '/\\');
            }

            return new Database(new PDO('sqlite:' . $path, null, null, $options));
        }

        throw new RuntimeException('Unsupported database driver: ' . $driver);
    }

    private static function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;
    }
}
