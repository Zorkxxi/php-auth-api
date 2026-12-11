<?php

declare(strict_types=1);

use App\Controller\AuthController;
use App\Controller\ClientController;
use App\Controller\ProfileController;
use App\Controller\SecurityController;
use App\Database\ConnectionFactory;
use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Repository\RateLimitRepository;
use App\Repository\UserRepository;
use App\Routing\Router;
use App\Service\AuthService;
use App\Service\CsrfToken;
use App\Service\FormTokenService;
use App\Service\RateLimiter;
use App\Service\SessionManager;

require dirname(__DIR__) . '/src/autoload.php';

try {
    $config = require dirname(__DIR__) . '/config.php';
    $database = ConnectionFactory::create($config['db']);
    $sessions = new SessionManager((bool) $config['session']['secure']);

    $users = new UserRepository($database);
    $rateLimits = new RateLimitRepository($database);
    $auth = new AuthService($users, $sessions);
    $csrf = new CsrfToken($sessions);
    $formTokens = new FormTokenService($sessions);
    $rateLimiter = new RateLimiter($rateLimits);

    $authMiddleware = new AuthMiddleware($auth);
    $csrfMiddleware = new CsrfMiddleware($csrf);

    $authController = new AuthController($auth, $rateLimiter, $formTokens);
    $profileController = new ProfileController($auth, $formTokens, $rateLimiter);
    $securityController = new SecurityController($csrf, $formTokens, $rateLimiter);
    $clientController = new ClientController();

    $router = new Router();
    $router->addGlobalMiddleware(new SecurityHeadersMiddleware());

    $router->add('GET', '/', static fn (Request $request): Response => $clientController->page('index.html'));
    $router->add('GET', '/login', static fn (Request $request): Response => $clientController->page('login.html'));
    $router->add('GET', '/register', static fn (Request $request): Response => $clientController->page('register.html'));
    $router->add('GET', '/profile', static fn (Request $request): Response => $clientController->page('profile.html'));
    $router->add('GET', '/app.js', static fn (Request $request): Response => $clientController->asset('app.js'));
    $router->add('GET', '/styles.css', static fn (Request $request): Response => $clientController->asset('styles.css'));

    $router->add('GET', '/api/form-token', [$securityController, 'formToken']);
    $router->add('POST', '/api/register', [$authController, 'register'], [$csrfMiddleware]);
    $router->add('POST', '/api/login', [$authController, 'login'], [$csrfMiddleware]);
    $router->add('POST', '/api/logout', [$authController, 'logout'], [$csrfMiddleware, $authMiddleware]);
    $router->add('GET', '/api/me', [$profileController, 'show'], [$authMiddleware]);
    $router->add('PATCH', '/api/me', [$profileController, 'update'], [$csrfMiddleware, $authMiddleware]);
    $router->add('POST', '/api/me/password', [$profileController, 'changePassword'], [$csrfMiddleware, $authMiddleware]);

    $response = $router->dispatch(Request::fromGlobals($config['trusted_proxies']));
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
