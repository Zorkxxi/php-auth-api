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

    public static function fromGlobals(): self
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
        $ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';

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

    public function ip(): string
    {
        return $this->ip;
    }

    public function server(string $key): mixed
    {
        return $this->server[$key] ?? null;
    }
}
