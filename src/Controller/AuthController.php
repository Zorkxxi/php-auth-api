<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;
use App\Support\Validator;

final class AuthController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function register(Request $request): Response
    {
        $input = Validator::registration($request->json());
        $user = $this->auth->register($input['name'], $input['email'], $input['password']);

        return Response::json(['user' => $this->auth->publicUser($user)], 201);
    }

    public function login(Request $request): Response
    {
        $input = Validator::login($request->json());
        $user = $this->auth->login($input['email'], $input['password']);

        return Response::json(['user' => $this->auth->publicUser($user)]);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        return Response::json(['ok' => true]);
    }
}
