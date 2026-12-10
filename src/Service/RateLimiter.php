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
    private const ACCOUNT_LOGIN_WINDOW_SECONDS = 3600;
    private const ACCOUNT_LOGIN_FAILURE_THRESHOLD = 10;
    private const ACCOUNT_LOGIN_BASE_DELAY_SECONDS = 30;
    private const ACCOUNT_LOGIN_MAX_DELAY_SECONDS = 1800;
    private const IP_LOGIN_WINDOW_SECONDS = 600;
    private const IP_LOGIN_FAILURE_THRESHOLD = 30;
    private const IP_LOGIN_BASE_DELAY_SECONDS = 30;
    private const IP_LOGIN_MAX_DELAY_SECONDS = 1800;
    private const REGISTER_WINDOW_SECONDS = 600;
    private const REGISTER_THRESHOLD = 10;
    private const PASSWORD_CHANGE_WINDOW_SECONDS = 900;
    private const PASSWORD_CHANGE_FAILURE_THRESHOLD = 5;
    private const PASSWORD_CHANGE_BASE_DELAY_SECONDS = 15;
    private const PASSWORD_CHANGE_MAX_DELAY_SECONDS = 900;
    private const FORM_TOKEN_WINDOW_SECONDS = 600;
    private const FORM_TOKEN_THRESHOLD = 60;
    private const RETENTION_SECONDS = 3600;
    private const SWEEP_PROBABILITY_PERCENT = 2;

    public function __construct(private readonly RateLimitRepository $attempts)
    {
    }

    public function assertLoginAllowed(string $ip, string $email): void
    {
        $this->sweepExpired();

        $now = time();
        $pairSince = $now - self::LOGIN_WINDOW_SECONDS;
        $pairFailures = $this->attempts->countLoginFailures($ip, $email, $pairSince);
        $this->assertProgressiveBackoff(
            $pairFailures,
            $pairFailures >= self::LOGIN_FAILURE_THRESHOLD ? $this->attempts->lastLoginFailureAt($ip, $email) : null,
            self::LOGIN_FAILURE_THRESHOLD,
            self::LOGIN_BASE_DELAY_SECONDS,
            self::LOGIN_MAX_DELAY_SECONDS,
            'Слишком много попыток входа. Попробуйте позже.'
        );

        $accountSince = $now - self::ACCOUNT_LOGIN_WINDOW_SECONDS;
        $accountFailures = $this->attempts->countAccountLoginFailures($email, $accountSince);
        $this->assertProgressiveBackoff(
            $accountFailures,
            $accountFailures >= self::ACCOUNT_LOGIN_FAILURE_THRESHOLD ? $this->attempts->lastAccountLoginFailureAt($email) : null,
            self::ACCOUNT_LOGIN_FAILURE_THRESHOLD,
            self::ACCOUNT_LOGIN_BASE_DELAY_SECONDS,
            self::ACCOUNT_LOGIN_MAX_DELAY_SECONDS,
            'Слишком много попыток входа в этот аккаунт. Попробуйте позже.'
        );

        $ipSince = $now - self::IP_LOGIN_WINDOW_SECONDS;
        $ipFailures = $this->attempts->countIpLoginFailures($ip, $ipSince);
        $this->assertProgressiveBackoff(
            $ipFailures,
            $ipFailures >= self::IP_LOGIN_FAILURE_THRESHOLD ? $this->attempts->lastIpLoginFailureAt($ip) : null,
            self::IP_LOGIN_FAILURE_THRESHOLD,
            self::IP_LOGIN_BASE_DELAY_SECONDS,
            self::IP_LOGIN_MAX_DELAY_SECONDS,
            'Слишком много попыток входа с этого адреса. Попробуйте позже.'
        );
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
        $this->sweepExpired();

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

    public function assertPasswordChangeAllowed(int $userId): void
    {
        $this->sweepExpired();

        $since = time() - self::PASSWORD_CHANGE_WINDOW_SECONDS;
        $failures = $this->attempts->countPasswordChangeFailures($userId, $since);
        $this->assertProgressiveBackoff(
            $failures,
            $failures >= self::PASSWORD_CHANGE_FAILURE_THRESHOLD ? $this->attempts->lastPasswordChangeFailureAt($userId) : null,
            self::PASSWORD_CHANGE_FAILURE_THRESHOLD,
            self::PASSWORD_CHANGE_BASE_DELAY_SECONDS,
            self::PASSWORD_CHANGE_MAX_DELAY_SECONDS,
            'Слишком много попыток смены пароля. Попробуйте позже.'
        );
    }

    public function recordPasswordChangeFailure(int $userId, string $ip): void
    {
        $this->attempts->recordPasswordChangeFailure($userId, $ip);
    }

    public function clearPasswordChangeFailures(int $userId): void
    {
        $this->attempts->clearPasswordChangeFailures($userId);
    }

    public function assertFormTokenAllowed(string $ip): void
    {
        $this->sweepExpired();

        $since = time() - self::FORM_TOKEN_WINDOW_SECONDS;
        $count = $this->attempts->countFormTokenRequests($ip, $since);

        if ($count < self::FORM_TOKEN_THRESHOLD) {
            return;
        }

        $oldestAt = $this->attempts->oldestFormTokenRequestAt($ip, $since) ?? time();
        $retryAfter = max(1, ($oldestAt + self::FORM_TOKEN_WINDOW_SECONDS) - time());

        throw ApiException::tooManyRequests(
            'Слишком частые запросы токена формы. Попробуйте позже.',
            $retryAfter
        );
    }

    public function recordFormTokenRequest(string $ip): void
    {
        $this->attempts->recordFormTokenRequest($ip);
    }

    private function assertProgressiveBackoff(
        int $failures,
        ?int $lastFailureAt,
        int $threshold,
        int $baseDelay,
        int $maxDelay,
        string $message,
    ): void {
        if ($failures < $threshold) {
            return;
        }

        $lastFailureAt ??= time();
        $step = min(6, $failures - $threshold);
        $delay = min($maxDelay, $baseDelay * (2 ** $step));
        $retryAfter = ($lastFailureAt + $delay) - time();

        if ($retryAfter > 0) {
            throw ApiException::tooManyRequests($message, $retryAfter);
        }
    }

    private function sweepExpired(): void
    {
        if (random_int(1, 100) > self::SWEEP_PROBABILITY_PERCENT) {
            return;
        }

        $this->attempts->deleteExpired(time() - self::RETENTION_SECONDS);
    }
}
