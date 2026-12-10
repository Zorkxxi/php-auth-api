<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Database\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/autoload.php';

$config = require __DIR__ . '/config.php';
$database = ConnectionFactory::create($config['db']);
$driver = $database->driver();

createMigrationsTable($database, $driver);

$appliedRows = $database->fetchAll('SELECT migration FROM schema_migrations');
$applied = array_column($appliedRows, 'migration');
$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

foreach ($files as $file) {
    $migration = basename($file);

    if (in_array($migration, $applied, true)) {
        echo "skip {$migration}\n";
        continue;
    }

    $sql = (string) file_get_contents($file);

    if ($driver === 'sqlite') {
        $sql = convertMysqlSqlToSqlite($sql);
    }

    $applyMigration = static function () use ($database, $sql, $migration): void {
        foreach (splitStatements($sql) as $statement) {
            $database->execute($statement);
        }

        $database->execute(
            'INSERT INTO schema_migrations (migration, applied_at) VALUES (:migration, :applied_at)',
            ['migration' => $migration, 'applied_at' => time()]
        );
    };

    // MySQL commits DDL implicitly, so wrapping these migrations in a transaction
    // makes PDO::commit() fail after the first CREATE statement.
    if ($driver === 'sqlite') {
        $database->transaction($applyMigration);
    } else {
        $applyMigration();
    }

    echo "applied {$migration}\n";
}

function createMigrationsTable(Database $database, string $driver): void
{
    if ($driver === 'sqlite') {
        $database->execute(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                migration VARCHAR(255) NOT NULL PRIMARY KEY,
                applied_at INTEGER NOT NULL
            )'
        );

        return;
    }

    $database->execute(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            migration VARCHAR(255) NOT NULL PRIMARY KEY,
            applied_at INTEGER NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function convertMysqlSqlToSqlite(string $sql): string
{
    $sql = (string) preg_replace(
        '/\bINTEGER\s+NOT\s+NULL\s+AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i',
        'INTEGER PRIMARY KEY AUTOINCREMENT',
        $sql
    );

    return (string) preg_replace('/\)\s*ENGINE\s*=[^;]+;/i', ');', $sql);
}

/**
 * @return list<string>
 */
function splitStatements(string $sql): array
{
    $statements = [];

    foreach (explode(';', $sql) as $statement) {
        $statement = trim($statement);

        if ($statement !== '') {
            $statements[] = $statement;
        }
    }

    return $statements;
}
