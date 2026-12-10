<?php

declare(strict_types=1);

return [
    'db' => [
        'driver' => getenv('DB_DRIVER') ?: 'mysql',
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'database' => getenv('DB_DATABASE') ?: 'askona_auth',
        'username' => getenv('DB_USERNAME') ?: 'askona',
        'password' => getenv('DB_PASSWORD') ?: 'askona_dev_password',
        'sqlite_database' => getenv('DB_SQLITE_DATABASE') ?: __DIR__ . '/var/app.sqlite',
    ],
    'session' => [
        'secure' => filter_var(getenv('SESSION_SECURE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    ],
];
