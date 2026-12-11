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

createMigrationsTable($database);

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

    foreach (splitStatements($sql) as $statement) {
        $database->execute($statement);
    }

    $database->execute(
        'INSERT INTO schema_migrations (migration, applied_at) VALUES (:migration, :applied_at)',
        ['migration' => $migration, 'applied_at' => time()]
    );

    echo "applied {$migration}\n";
}

function createMigrationsTable(Database $database): void
{
    $database->execute(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            migration VARCHAR(255) NOT NULL PRIMARY KEY,
            applied_at INTEGER NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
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
