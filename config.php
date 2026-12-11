<?php

declare(strict_types=1);

return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'database' => getenv('DB_DATABASE') ?: 'auth_api',
        'username' => getenv('DB_USERNAME') ?: 'auth_user',
        'password' => getenv('DB_PASSWORD') ?: 'auth_dev_password',
    ],
    'session' => [
        'secure' => filter_var(getenv('SESSION_SECURE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    ],
    'trusted_proxies' => array_values(array_filter(array_map(
        static fn (string $proxy): string => trim($proxy),
        explode(',', (string) (getenv('TRUSTED_PROXIES') ?: ''))
    ))),
];
