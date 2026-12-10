<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class ApiException extends RuntimeException
{
    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $code, string $message): self
    {
        return new self(400, $code, $message);
    }

    public static function unauthorized(string $code, string $message): self
    {
        return new self(401, $code, $message);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self(403, $code, $message);
    }

    public static function notFound(string $code = 'not_found', string $message = 'Ресурс не найден.'): self
    {
        return new self(404, $code, $message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(409, $code, $message);
    }

    /**
     * @param array<string, string> $fields
     */
    public static function validationFailed(array $fields, string $message = 'Проверьте корректность полей формы.'): self
    {
        return new self(422, 'validation_failed', $message, $fields);
    }

    public static function tooManyRequests(string $message, int $retryAfter): self
    {
        return new self(429, 'too_many_requests', $message, [], ['Retry-After' => (string) $retryAfter]);
    }
}
