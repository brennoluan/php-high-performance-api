<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Application\Actions\LoginAction;
use App\Application\Validators\RequestValidator;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Http\ContentNegotiator;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;
use App\Infrastructure\Security\AuthContext;
use App\Presentation\Middleware\AuthenticationMiddleware;

final readonly class AuthController
{
    public function __construct(
        private LoginAction $loginAction,
        private RequestValidator $validator,
        private ContentNegotiator $negotiator,
        private ResponseFactory $responseFactory,
    ) {
    }

    public function login(Request $request): Response
    {
        $this->negotiator->assertJsonContentTypeIfHasBody($request);
        $dto = $this->validator->validateLogin($request->json());

        return $this->responseFactory->ok($this->loginAction->execute($dto));
    }

    public function me(Request $request): Response
    {
        $auth = $request->attribute(AuthenticationMiddleware::AUTH_ATTRIBUTE);
        if (!$auth instanceof AuthContext) {
            throw new UnauthorizedException('Authentication required.');
        }

        return $this->responseFactory->ok([
            'auth' => $auth->toArray(),
            'request_id' => $request->requestId,
        ]);
    }
}
