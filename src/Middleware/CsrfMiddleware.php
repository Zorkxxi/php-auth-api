<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Service\CsrfToken;

final class CsrfMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly CsrfToken $csrf)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        $token = $request->header('X-CSRF-Token');

        if ($token === null && $this->hasJsonBody($request)) {
            $body = $request->json();
            $bodyToken = $body['_csrf'] ?? null;
            $token = is_string($bodyToken) ? $bodyToken : null;
        }

        if (!$this->csrf->validate($token)) {
            throw ApiException::forbidden('csrf_token_invalid', 'Недействительный или отсутствующий CSRF-токен.');
        }

        return $next($request);
    }

    private function hasJsonBody(Request $request): bool
    {
        $contentType = $request->header('Content-Type');

        return $contentType !== null && str_starts_with(strtolower($contentType), 'application/json');
    }
}
