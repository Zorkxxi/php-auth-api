<?php

declare(strict_types=1);

namespace App\Service;

final class CsrfToken
{
    private const SESSION_KEY = '_csrf_token';

    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function token(): string
    {
        $this->sessions->start();

        if (!isset($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_KEY];
    }

    public function validate(?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }

        return hash_equals($this->token(), $token);
    }
}
