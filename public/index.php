<?php

declare(strict_types=1);

use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Middleware\SecurityHeadersMiddleware;
use App\Routing\Router;

require dirname(__DIR__) . '/src/autoload.php';

$request = Request::fromGlobals();
$router = new Router();
$router->addGlobalMiddleware(new SecurityHeadersMiddleware());

try {
    $response = $router->dispatch($request);
} catch (ApiException $exception) {
    $response = errorResponse($exception);
} catch (Throwable) {
    $response = Response::json([
        'error' => [
            'code' => 'internal_error',
            'message' => 'Внутренняя ошибка сервера.',
        ],
    ], 500);
}

$response->send();

function errorResponse(ApiException $exception): Response
{
    $error = [
        'code' => $exception->errorCode,
        'message' => $exception->getMessage(),
    ];

    if ($exception->fields !== []) {
        $error['fields'] = $exception->fields;
    }

    $response = Response::json(['error' => $error], $exception->status);

    foreach ($exception->headers as $name => $value) {
        $response = $response->withHeader($name, $value);
    }

    return $response;
}
