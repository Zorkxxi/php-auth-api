<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiException;
use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;
use App\Service\FormTokenService;
use App\Service\RateLimiter;
use App\Support\Validator;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly RateLimiter $rateLimiter,
        private readonly FormTokenService $formTokens,
    ) {
    }

    public function register(Request $request): Response
    {
        $this->rateLimiter->assertRegistrationAllowed($request->ip());
        $this->rateLimiter->recordRegistration($request->ip());

        $data = $request->json();

        if ($this->honeypotFilled($data)) {
            return Response::json(['ok' => true], 201);
        }

        $input = Validator::registration($data);
        $this->formTokens->validate($this->formToken($data));

        $user = $this->auth->register($input['name'], $input['email'], $input['password']);

        return Response::json(['user' => $this->auth->publicUser($user)], 201);
    }

    public function login(Request $request): Response
    {
        $data = $request->json();

        if ($this->honeypotFilled($data)) {
            return Response::json(['ok' => true]);
        }

        $input = Validator::login($data);
        $this->rateLimiter->assertLoginAllowed($request->ip(), $input['email']);
        $this->formTokens->validate($this->formToken($data));

        try {
            $user = $this->auth->login($input['email'], $input['password']);
        } catch (ApiException $exception) {
            if ($exception->errorCode === 'invalid_credentials') {
                $this->rateLimiter->recordLoginFailure($request->ip(), $input['email']);
            }

            throw $exception;
        }

        $this->rateLimiter->clearLoginFailures($request->ip(), $input['email']);

        return Response::json(['user' => $this->auth->publicUser($user)]);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        return Response::json(['ok' => true]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function formToken(array $data): string
    {
        $token = $data['form_token'] ?? '';

        return is_string($token) ? $token : '';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function honeypotFilled(array $data): bool
    {
        return isset($data['website']) && is_string($data['website']) && trim($data['website']) !== '';
    }
}
