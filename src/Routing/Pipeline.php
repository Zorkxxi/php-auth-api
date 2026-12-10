<?php

declare(strict_types=1);

namespace App\Routing;

use App\Http\Request;
use App\Http\Response;
use App\Middleware\MiddlewareInterface;

final class Pipeline
{
    /**
     * @param list<MiddlewareInterface> $middlewares
     * @param callable(Request): Response $endpoint
     */
    public static function run(Request $request, array $middlewares, callable $endpoint): Response
    {
        $next = static fn (Request $currentRequest): Response => $endpoint($currentRequest);

        foreach (array_reverse($middlewares) as $middleware) {
            $currentNext = $next;
            $next = static fn (Request $currentRequest): Response => $middleware->process($currentRequest, $currentNext);
        }

        return $next($request);
    }
}
