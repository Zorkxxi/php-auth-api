<?php

declare(strict_types=1);

use App\Controller\AuthController;
use App\Controller\ProfileController;
use App\Database\ConnectionFactory;
use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Repository\UserRepository;
use App\Routing\Router;
use App\Service\AuthService;
use App\Service\SessionManager;

require dirname(__DIR__) . '/src/autoload.php';

try {
    $config = require dirname(__DIR__) . '/config.php';
    $database = ConnectionFactory::create($config['db']);
    $sessions = new SessionManager((bool) $config['session']['secure']);
    $sessions->start();

    $users = new UserRepository($database);
    $auth = new AuthService($users, $sessions);
    $authMiddleware = new AuthMiddleware($auth);

    $authController = new AuthController($auth);
    $profileController = new ProfileController($auth);

    $router = new Router();
    $router->addGlobalMiddleware(new SecurityHeadersMiddleware());

    $router->add('POST', '/api/register', [$authController, 'register']);
    $router->add('POST', '/api/login', [$authController, 'login']);
    $router->add('POST', '/api/logout', [$authController, 'logout'], [$authMiddleware]);
    $router->add('GET', '/api/me', [$profileController, 'show'], [$authMiddleware]);
    $router->add('PATCH', '/api/me', [$profileController, 'update'], [$authMiddleware]);
    $router->add('POST', '/api/me/password', [$profileController, 'changePassword'], [$authMiddleware]);

    $response = $router->dispatch(Request::fromGlobals());
} catch (ApiException $exception) {
    $response = SecurityHeadersMiddleware::apply(errorResponse($exception));
} catch (Throwable) {
    $response = SecurityHeadersMiddleware::apply(Response::json([
        'error' => [
            'code' => 'internal_error',
            'message' => 'Внутренняя ошибка сервера.',
        ],
    ], 500));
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
