<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;
use App\Support\Validator;

final class ProfileController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function show(Request $request): Response
    {
        $user = $this->auth->requireUser();

        return Response::json(['user' => $this->auth->publicUser($user)]);
    }

    public function update(Request $request): Response
    {
        $user = $this->auth->requireUser();
        $updates = Validator::profileUpdate($request->json());
        $updatedUser = $this->auth->updateProfile($user, $updates);

        return Response::json(['user' => $this->auth->publicUser($updatedUser)]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->auth->requireUser();
        $input = Validator::passwordChange($request->json());
        $this->auth->changePassword($user, $input['current_password'], $input['password']);

        return Response::json(['ok' => true]);
    }
}
