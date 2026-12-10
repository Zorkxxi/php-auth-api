<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\ApiException;

final class FormTokenService
{
    private const SECRET_KEY = '_form_secret';
    private const TOKENS_KEY = '_form_tokens';
    private const MIN_FILL_SECONDS = 2;
    private const MAX_AGE_SECONDS = 900;
    private const MAX_STORED_TOKENS = 20;

    public function __construct(private readonly SessionManager $sessions)
    {
    }

    /**
     * @return array{token: string, min_fill_seconds: int, expires_in: int}
     */
    public function issue(): array
    {
        $this->sessions->start();
        $secret = $this->secret();
        $issuedAt = time();
        $nonce = bin2hex(random_bytes(16));
        $payload = base64UrlEncode((string) json_encode(['iat' => $issuedAt, 'nonce' => $nonce]));
        $signature = hash_hmac('sha256', $payload, $secret);

        $tokens = $this->tokens();
        $tokens[$nonce] = $issuedAt;
        $_SESSION[self::TOKENS_KEY] = $this->prune($tokens);

        return [
            'token' => $payload . '.' . $signature,
            'min_fill_seconds' => self::MIN_FILL_SECONDS,
            'expires_in' => self::MAX_AGE_SECONDS,
        ];
    }

    public function validate(string $token): void
    {
        $this->sessions->start();
        $parts = explode('.', $token);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw $this->invalidToken();
        }

        [$payload, $signature] = $parts;
        $expectedSignature = hash_hmac('sha256', $payload, $this->secret());

        if (!hash_equals($expectedSignature, $signature)) {
            throw $this->invalidToken();
        }

        $decoded = json_decode(base64UrlDecode($payload), true);

        if (!is_array($decoded) || !isset($decoded['iat'], $decoded['nonce']) || !is_int($decoded['iat']) || !is_string($decoded['nonce'])) {
            throw $this->invalidToken();
        }

        $tokens = $this->tokens();
        $nonce = $decoded['nonce'];
        $issuedAt = $decoded['iat'];

        if (!isset($tokens[$nonce]) || (int) $tokens[$nonce] !== $issuedAt) {
            throw $this->invalidToken();
        }

        unset($tokens[$nonce]);
        $_SESSION[self::TOKENS_KEY] = $tokens;

        $age = time() - $issuedAt;

        if ($age < self::MIN_FILL_SECONDS) {
            throw new ApiException(
                422,
                'form_too_fast',
                'Форма отправлена слишком быстро.',
                ['form_token' => 'Повторите отправку формы чуть позже.']
            );
        }

        if ($age > self::MAX_AGE_SECONDS) {
            throw new ApiException(
                422,
                'form_token_expired',
                'Срок действия токена формы истёк.',
                ['form_token' => 'Обновите страницу и повторите отправку.']
            );
        }
    }

    private function secret(): string
    {
        if (!isset($_SESSION[self::SECRET_KEY]) || !is_string($_SESSION[self::SECRET_KEY])) {
            $_SESSION[self::SECRET_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SECRET_KEY];
    }

    /**
     * @return array<string, int>
     */
    private function tokens(): array
    {
        $tokens = $_SESSION[self::TOKENS_KEY] ?? [];

        if (!is_array($tokens)) {
            return [];
        }

        /** @var array<string, int> $tokens */
        return $tokens;
    }

    /**
     * @param array<string, int> $tokens
     * @return array<string, int>
     */
    private function prune(array $tokens): array
    {
        $threshold = time() - self::MAX_AGE_SECONDS;

        foreach ($tokens as $nonce => $issuedAt) {
            if ((int) $issuedAt < $threshold) {
                unset($tokens[$nonce]);
            }
        }

        if (count($tokens) > self::MAX_STORED_TOKENS) {
            $tokens = array_slice($tokens, -self::MAX_STORED_TOKENS, null, true);
        }

        return $tokens;
    }

    private function invalidToken(): ApiException
    {
        return new ApiException(
            422,
            'form_token_invalid',
            'Токен формы недействителен или уже использован.',
            ['form_token' => 'Обновите страницу и повторите отправку.']
        );
    }
}

function base64UrlEncode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function base64UrlDecode(string $value): string
{
    $remainder = strlen($value) % 4;

    if ($remainder > 0) {
        $value .= str_repeat('=', 4 - $remainder);
    }

    return (string) base64_decode(strtr($value, '-_', '+/'), true);
}
