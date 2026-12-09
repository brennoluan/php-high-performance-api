<?php

declare(strict_types=1);

namespace App\Presentation\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Infrastructure\Security\JwtTokenService;

final readonly class AuthenticationMiddleware implements MiddlewareInterface
{
    public const string AUTH_ATTRIBUTE = 'auth_context';

    public function __construct(
        private JwtTokenService $jwt,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $token = $request->bearerToken();
        if ($token === null) {
            throw new UnauthorizedException('Missing Bearer authorization token.');
        }

        $context = $this->jwt->verify($token);

        return $handler->handle($request->withAttribute(self::AUTH_ATTRIBUTE, $context));
    }
}
