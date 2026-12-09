<?php

declare(strict_types=1);

namespace App\Presentation\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Domain\Enums\UserRole;
use App\Infrastructure\Security\AuthContext;

final readonly class AuthorizationMiddleware implements MiddlewareInterface
{
    /**
     * @param list<UserRole> $allowedRoles
     */
    public function __construct(
        private array $allowedRoles = [UserRole::ADMIN],
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $auth = $request->attribute(AuthenticationMiddleware::AUTH_ATTRIBUTE);
        if (!$auth instanceof AuthContext) {
            throw new UnauthorizedException('Authentication context is missing.');
        }

        if (!in_array($auth->role, $this->allowedRoles, true)) {
            throw new ForbiddenException('Insufficient permissions for this resource.');
        }

        return $handler->handle($request);
    }
}
