<?php

declare(strict_types=1);

namespace App\Routing;

use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Middleware\MiddlewareInterface;
use Closure;

final class Router
{
    /**
     * @var list<array{method: string, path: string, handler: Closure, middlewares: list<MiddlewareInterface>}>
     */
    private array $routes = [];

    /** @var list<MiddlewareInterface> */
    private array $globalMiddlewares = [];

    public function addGlobalMiddleware(MiddlewareInterface $middleware): void
    {
        $this->globalMiddlewares[] = $middleware;
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middlewares
     */
    public function add(string $method, string $path, callable $handler, array $middlewares = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'handler' => Closure::fromCallable($handler),
            'middlewares' => $middlewares,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if ($route['path'] !== $request->path) {
                continue;
            }

            if ($route['method'] !== $request->method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            return Pipeline::run(
                $request,
                [...$this->globalMiddlewares, ...$route['middlewares']],
                $route['handler']
            );
        }

        if ($allowedMethods !== []) {
            throw new ApiException(
                405,
                'method_not_allowed',
                'Метод не поддерживается для этого пути.',
                [],
                ['Allow' => implode(', ', array_unique($allowedMethods))]
            );
        }

        throw ApiException::notFound();
    }
}
