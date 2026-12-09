<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Application\Actions\CreateUserAction;
use App\Application\Actions\DeleteUserAction;
use App\Application\Actions\GetUserAction;
use App\Application\Actions\ListUsersAction;
use App\Application\Actions\UpdateUserAction;
use App\Application\Validators\RequestValidator;
use App\Core\Exceptions\BadRequestException;
use App\Core\Http\ContentNegotiator;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;
use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\ValueObjects\Pagination;

final readonly class UserController
{
    public function __construct(
        private ListUsersAction $listUsers,
        private GetUserAction $getUser,
        private CreateUserAction $createUser,
        private UpdateUserAction $updateUser,
        private DeleteUserAction $deleteUser,
        private RequestValidator $validator,
        private ContentNegotiator $negotiator,
        private ResponseFactory $responseFactory,
    ) {
    }

    public function index(Request $request): Response
    {
        $this->negotiator->assertAcceptsJson($request);

        $pagination = new Pagination(
            page: $request->queryInt('page', 1, 1, 10000),
            perPage: $request->queryInt('per_page', 20, 1, 100),
        );

        $statusParam = $request->queryString('status');
        $status = null;
        if ($statusParam !== '') {
            $status = UserStatus::tryFrom(strtolower($statusParam));
            if ($status === null) {
                throw new BadRequestException('Invalid status filter. Allowed: active, inactive.');
            }
        }

        $roleParam = $request->queryString('role');
        $role = null;
        if ($roleParam !== '') {
            $role = UserRole::tryFrom(strtolower($roleParam));
            if ($role === null) {
                throw new BadRequestException('Invalid role filter. Allowed: user, admin.');
            }
        }

        $sortBy = $request->queryString('sort', 'id');
        $sortDir = strtoupper($request->queryString('order', 'DESC'));

        $result = $this->listUsers->execute($pagination, $status, $role, $sortBy, $sortDir);

        return $this->responseFactory->ok($result['items'], $result['meta']);
    }

    public function show(Request $request): Response
    {
        $this->negotiator->assertAcceptsJson($request);
        $user = $this->getUser->execute($request->routeParamInt('id'));

        return $this->responseFactory->ok($user->toArray());
    }

    public function store(Request $request): Response
    {
        $this->negotiator->assertJsonContentTypeIfHasBody($request);
        $dto = $this->validator->validateCreateUser($request->json());
        $user = $this->createUser->execute($dto);

        return $this->responseFactory->created($user->toArray());
    }

    public function update(Request $request): Response
    {
        $this->negotiator->assertJsonContentTypeIfHasBody($request);
        $id = $request->routeParamInt('id');
        $dto = $this->validator->validateUpdateUser($request->json());
        $user = $this->updateUser->execute($id, $dto);

        return $this->responseFactory->ok($user->toArray());
    }

    public function destroy(Request $request): Response
    {
        $this->deleteUser->execute($request->routeParamInt('id'));

        return $this->responseFactory->noContent();
    }
}
