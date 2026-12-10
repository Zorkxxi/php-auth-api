<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;

final class RateLimitRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function recordLoginFailure(string $ip, string $email): void
    {
        $this->database->execute(
            'INSERT INTO login_attempts (ip, email, created_at) VALUES (:ip, :email, :created_at)',
            ['ip' => $ip, 'email' => $email, 'created_at' => time()]
        );
    }

    public function countLoginFailures(string $ip, string $email, int $since): int
    {
        $row = $this->database->fetch(
            'SELECT COUNT(*) AS aggregate FROM login_attempts
             WHERE ip = :ip AND email = :email AND created_at >= :since',
            ['ip' => $ip, 'email' => $email, 'since' => $since]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function lastLoginFailureAt(string $ip, string $email): ?int
    {
        $row = $this->database->fetch(
            'SELECT MAX(created_at) AS last_attempt FROM login_attempts WHERE ip = :ip AND email = :email',
            ['ip' => $ip, 'email' => $email]
        );

        return isset($row['last_attempt']) ? (int) $row['last_attempt'] : null;
    }

    public function clearLoginFailures(string $ip, string $email): void
    {
        $this->database->execute(
            'DELETE FROM login_attempts WHERE ip = :ip AND email = :email',
            ['ip' => $ip, 'email' => $email]
        );
    }

    public function recordRegistration(string $ip): void
    {
        $this->database->execute(
            'INSERT INTO registration_attempts (ip, created_at) VALUES (:ip, :created_at)',
            ['ip' => $ip, 'created_at' => time()]
        );
    }

    public function countRegistrations(string $ip, int $since): int
    {
        $row = $this->database->fetch(
            'SELECT COUNT(*) AS aggregate FROM registration_attempts WHERE ip = :ip AND created_at >= :since',
            ['ip' => $ip, 'since' => $since]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function oldestRegistrationAt(string $ip, int $since): ?int
    {
        $row = $this->database->fetch(
            'SELECT MIN(created_at) AS first_attempt FROM registration_attempts WHERE ip = :ip AND created_at >= :since',
            ['ip' => $ip, 'since' => $since]
        );

        return isset($row['first_attempt']) ? (int) $row['first_attempt'] : null;
    }
}
