<?php

declare(strict_types=1);

namespace App\Http;

final class Request
{
    private ?array $jsonBody = null;

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $server
     */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $headers,
        private readonly string $body,
        private readonly array $server,
        private readonly string $ip,
    ) {
    }

    /**
     * @param array<int, string> $trustedProxies
     */
    public static function fromGlobals(array $trustedProxies = []): self
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[strtolower($name)] = $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
        $method = strtoupper(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET');
        $remoteIp = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
        $ip = self::resolveClientIp($remoteIp, $headers['x-forwarded-for'] ?? null, $trustedProxies);

        return new self(
            $method,
            is_string($path) && $path !== '' ? $path : '/',
            $headers,
            (string) file_get_contents('php://input'),
            $_SERVER,
            $ip
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->jsonBody !== null) {
            return $this->jsonBody;
        }

        $contentType = $this->header('Content-Type');
        $mediaType = $contentType === null ? '' : strtolower(trim((string) strtok($contentType, ';')));

        if ($mediaType !== 'application/json') {
            throw ApiException::badRequest('invalid_content_type', 'Ожидается тело запроса в формате JSON.');
        }

        if (trim($this->body) === '') {
            throw ApiException::badRequest('invalid_json', 'Тело запроса содержит некорректный JSON.');
        }

        $decoded = json_decode($this->body, true);

        if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            throw ApiException::badRequest('invalid_json', 'Тело запроса содержит некорректный JSON.');
        }

        $this->jsonBody = $decoded;

        return $this->jsonBody;
    }

    /**
     * @param array<int, string> $trustedProxies
     */
    private static function resolveClientIp(string $remoteIp, ?string $forwardedFor, array $trustedProxies): string
    {
        if ($forwardedFor === null || trim($forwardedFor) === '' || !self::isTrustedProxy($remoteIp, $trustedProxies)) {
            return $remoteIp;
        }

        $candidates = [];

        foreach (explode(',', $forwardedFor) as $candidate) {
            $candidate = trim($candidate);

            if (!filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $remoteIp;
            }

            $candidates[] = $candidate;
        }

        for ($index = count($candidates) - 1; $index >= 0; $index--) {
            if (!self::isTrustedProxy($candidates[$index], $trustedProxies)) {
                return $candidates[$index];
            }
        }

        return $remoteIp;
    }

    /**
     * @param array<int, string> $trustedProxies
     */
    private static function isTrustedProxy(string $ip, array $trustedProxies): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        foreach ($trustedProxies as $proxy) {
            $proxy = trim($proxy);

            if ($proxy === '') {
                continue;
            }

            if (str_contains($proxy, '/')) {
                if (self::ipMatchesCidr($ip, $proxy)) {
                    return true;
                }

                continue;
            }

            $packedIp = inet_pton($ip);
            $packedProxy = inet_pton($proxy);

            if ($packedIp !== false && $packedProxy !== false && $packedIp === $packedProxy) {
                return true;
            }
        }

        return false;
    }

    private static function ipMatchesCidr(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr);

        if (count($parts) !== 2 || !filter_var($parts[0], FILTER_VALIDATE_IP) || !ctype_digit($parts[1])) {
            return false;
        }

        $packedIp = inet_pton($ip);
        $packedNetwork = inet_pton($parts[0]);

        if ($packedIp === false || $packedNetwork === false || strlen($packedIp) !== strlen($packedNetwork)) {
            return false;
        }

        $prefixLength = (int) $parts[1];
        $addressLength = strlen($packedNetwork) * 8;

        if ($prefixLength > $addressLength) {
            return false;
        }

        $wholeBytes = intdiv($prefixLength, 8);
        $remainingBits = $prefixLength % 8;

        if ($wholeBytes > 0 && substr($packedIp, 0, $wholeBytes) !== substr($packedNetwork, 0, $wholeBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xff << (8 - $remainingBits)) & 0xff;

        return (ord($packedIp[$wholeBytes]) & $mask) === (ord($packedNetwork[$wholeBytes]) & $mask);
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function server(string $key): mixed
    {
        return $this->server[$key] ?? null;
    }
}
