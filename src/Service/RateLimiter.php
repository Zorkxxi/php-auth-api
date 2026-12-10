<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\ApiException;
use App\Repository\RateLimitRepository;

final class RateLimiter
{
    private const LOGIN_WINDOW_SECONDS = 900;
    private const LOGIN_FAILURE_THRESHOLD = 5;
    private const LOGIN_BASE_DELAY_SECONDS = 15;
    private const LOGIN_MAX_DELAY_SECONDS = 900;
    private const REGISTER_WINDOW_SECONDS = 600;
    private const REGISTER_THRESHOLD = 10;

    public function __construct(private readonly RateLimitRepository $attempts)
    {
    }

    public function assertLoginAllowed(string $ip, string $email): void
    {
        $since = time() - self::LOGIN_WINDOW_SECONDS;
        $failures = $this->attempts->countLoginFailures($ip, $email, $since);

        if ($failures < self::LOGIN_FAILURE_THRESHOLD) {
            return;
        }

        $lastFailureAt = $this->attempts->lastLoginFailureAt($ip, $email) ?? time();
        $step = min(6, $failures - self::LOGIN_FAILURE_THRESHOLD);
        $delay = min(
            self::LOGIN_MAX_DELAY_SECONDS,
            self::LOGIN_BASE_DELAY_SECONDS * (2 ** $step)
        );
        $retryAfter = ($lastFailureAt + $delay) - time();

        if ($retryAfter > 0) {
            throw ApiException::tooManyRequests(
                'Слишком много попыток входа. Попробуйте позже.',
                $retryAfter
            );
        }
    }

    public function recordLoginFailure(string $ip, string $email): void
    {
        $this->attempts->recordLoginFailure($ip, $email);
    }

    public function clearLoginFailures(string $ip, string $email): void
    {
        $this->attempts->clearLoginFailures($ip, $email);
    }

    public function assertRegistrationAllowed(string $ip): void
    {
        $since = time() - self::REGISTER_WINDOW_SECONDS;
        $count = $this->attempts->countRegistrations($ip, $since);

        if ($count < self::REGISTER_THRESHOLD) {
            return;
        }

        $oldestAt = $this->attempts->oldestRegistrationAt($ip, $since) ?? time();
        $retryAfter = max(1, ($oldestAt + self::REGISTER_WINDOW_SECONDS) - time());

        throw ApiException::tooManyRequests(
            'Слишком частые попытки регистрации. Попробуйте позже.',
            $retryAfter
        );
    }

    public function recordRegistration(string $ip): void
    {
        $this->attempts->recordRegistration($ip);
    }
}
