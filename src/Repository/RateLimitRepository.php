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
        $now = time();

        $this->database->transaction(function () use ($ip, $email, $now): void {
            $this->database->execute(
                'INSERT INTO login_attempts (ip, email, created_at) VALUES (:ip, :email, :created_at)',
                ['ip' => $ip, 'email' => $email, 'created_at' => $now]
            );
            $this->database->execute(
                'INSERT INTO login_failure_events (ip, email, created_at) VALUES (:ip, :email, :created_at)',
                ['ip' => $ip, 'email' => $email, 'created_at' => $now]
            );
        });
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

    public function countAccountLoginFailures(string $email, int $since): int
    {
        $row = $this->database->fetch(
            'SELECT COUNT(*) AS aggregate FROM login_failure_events
             WHERE email = :email AND created_at >= :since',
            ['email' => $email, 'since' => $since]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function lastAccountLoginFailureAt(string $email): ?int
    {
        $row = $this->database->fetch(
            'SELECT MAX(created_at) AS last_attempt FROM login_failure_events WHERE email = :email',
            ['email' => $email]
        );

        return isset($row['last_attempt']) ? (int) $row['last_attempt'] : null;
    }

    public function countIpLoginFailures(string $ip, int $since): int
    {
        $row = $this->database->fetch(
            'SELECT COUNT(*) AS aggregate FROM login_failure_events
             WHERE ip = :ip AND created_at >= :since',
            ['ip' => $ip, 'since' => $since]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function lastIpLoginFailureAt(string $ip): ?int
    {
        $row = $this->database->fetch(
            'SELECT MAX(created_at) AS last_attempt FROM login_failure_events WHERE ip = :ip',
            ['ip' => $ip]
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

    public function recordPasswordChangeFailure(int $userId, string $ip): void
    {
        $this->database->execute(
            'INSERT INTO password_change_attempts (user_id, ip, created_at) VALUES (:user_id, :ip, :created_at)',
            ['user_id' => $userId, 'ip' => $ip, 'created_at' => time()]
        );
    }

    public function countPasswordChangeFailures(int $userId, int $since): int
    {
        $row = $this->database->fetch(
            'SELECT COUNT(*) AS aggregate FROM password_change_attempts
             WHERE user_id = :user_id AND created_at >= :since',
            ['user_id' => $userId, 'since' => $since]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function lastPasswordChangeFailureAt(int $userId): ?int
    {
        $row = $this->database->fetch(
            'SELECT MAX(created_at) AS last_attempt FROM password_change_attempts WHERE user_id = :user_id',
            ['user_id' => $userId]
        );

        return isset($row['last_attempt']) ? (int) $row['last_attempt'] : null;
    }

    public function clearPasswordChangeFailures(int $userId): void
    {
        $this->database->execute(
            'DELETE FROM password_change_attempts WHERE user_id = :user_id',
            ['user_id' => $userId]
        );
    }

    public function recordFormTokenRequest(string $ip): void
    {
        $this->database->execute(
            'INSERT INTO form_token_requests (ip, created_at) VALUES (:ip, :created_at)',
            ['ip' => $ip, 'created_at' => time()]
        );
    }

    public function countFormTokenRequests(string $ip, int $since): int
    {
        $row = $this->database->fetch(
            'SELECT COUNT(*) AS aggregate FROM form_token_requests WHERE ip = :ip AND created_at >= :since',
            ['ip' => $ip, 'since' => $since]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    public function oldestFormTokenRequestAt(string $ip, int $since): ?int
    {
        $row = $this->database->fetch(
            'SELECT MIN(created_at) AS first_attempt FROM form_token_requests WHERE ip = :ip AND created_at >= :since',
            ['ip' => $ip, 'since' => $since]
        );

        return isset($row['first_attempt']) ? (int) $row['first_attempt'] : null;
    }

    public function deleteExpired(int $cutoff): void
    {
        $this->database->execute('DELETE FROM login_attempts WHERE created_at < :cutoff', ['cutoff' => $cutoff]);
        $this->database->execute('DELETE FROM login_failure_events WHERE created_at < :cutoff', ['cutoff' => $cutoff]);
        $this->database->execute('DELETE FROM registration_attempts WHERE created_at < :cutoff', ['cutoff' => $cutoff]);
        $this->database->execute('DELETE FROM password_change_attempts WHERE created_at < :cutoff', ['cutoff' => $cutoff]);
        $this->database->execute('DELETE FROM form_token_requests WHERE created_at < :cutoff', ['cutoff' => $cutoff]);
    }
}
