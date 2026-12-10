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

final class ProfileController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly FormTokenService $formTokens,
        private readonly RateLimiter $rateLimiter,
    ) {
    }

    public function show(Request $request): Response
    {
        $user = $this->auth->requireUser();

        return Response::json(['user' => $this->auth->publicUser($user)]);
    }

    public function update(Request $request): Response
    {
        $user = $this->auth->requireUser();
        $data = $request->json();

        if ($this->honeypotFilled($data)) {
            return Response::json(['user' => $this->auth->publicUser($user)]);
        }

        $updates = Validator::profileUpdate($data);
        $this->formTokens->validate($this->formToken($data));

        $updatedUser = $this->auth->updateProfile($user, $updates);

        return Response::json(['user' => $this->auth->publicUser($updatedUser)]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->auth->requireUser();
        $data = $request->json();

        if ($this->honeypotFilled($data)) {
            return Response::json(['ok' => true]);
        }

        $input = Validator::passwordChange($data);
        $this->formTokens->validate($this->formToken($data));
        $this->rateLimiter->assertPasswordChangeAllowed((int) $user['id']);

        try {
            $this->auth->changePassword($user, $input['current_password'], $input['password']);
        } catch (ApiException $exception) {
            if ($this->isCurrentPasswordFailure($exception)) {
                $this->rateLimiter->recordPasswordChangeFailure((int) $user['id'], $request->ip());
            }

            throw $exception;
        }

        $this->rateLimiter->clearPasswordChangeFailures((int) $user['id']);

        return Response::json(['ok' => true]);
    }

    private function isCurrentPasswordFailure(ApiException $exception): bool
    {
        return $exception->errorCode === 'validation_failed'
            && isset($exception->fields['current_password']);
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
