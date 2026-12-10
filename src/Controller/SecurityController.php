<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Service\CsrfToken;
use App\Service\FormTokenService;
use App\Service\RateLimiter;

final class SecurityController
{
    public function __construct(
        private readonly CsrfToken $csrf,
        private readonly FormTokenService $formTokens,
        private readonly RateLimiter $rateLimiter,
    ) {
    }

    public function formToken(Request $request): Response
    {
        $this->rateLimiter->assertFormTokenAllowed($request->ip());
        $this->rateLimiter->recordFormTokenRequest($request->ip());

        $formToken = $this->formTokens->issue();

        return Response::json([
            'csrf_token' => $this->csrf->token(),
            'form_token' => $formToken['token'],
            'min_fill_seconds' => $formToken['min_fill_seconds'],
            'expires_in' => $formToken['expires_in'],
        ]);
    }
}
