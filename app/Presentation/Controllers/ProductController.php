<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Application\Actions\CreateProductAction;
use App\Application\Actions\GetProductAction;
use App\Application\Actions\ListProductsAction;
use App\Application\Validators\RequestValidator;
use App\Core\Http\ContentNegotiator;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;
use App\Domain\ValueObjects\Pagination;

final readonly class ProductController
{
    public function __construct(
        private ListProductsAction $listProducts,
        private GetProductAction $getProduct,
        private CreateProductAction $createProduct,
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

        $category = $request->queryString('category');
        $activeParam = $request->queryString('active');
        $active = match (strtolower($activeParam)) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };

        $sortBy = $request->queryString('sort', 'id');
        $sortDir = strtoupper($request->queryString('order', 'DESC'));

        $result = $this->listProducts->execute(
            $pagination,
            $category !== '' ? $category : null,
            $active,
            $sortBy,
            $sortDir,
        );

        return $this->responseFactory->ok($result['items'], $result['meta']);
    }

    public function show(Request $request): Response
    {
        $this->negotiator->assertAcceptsJson($request);
        $product = $this->getProduct->execute($request->routeParamInt('id'));

        return $this->responseFactory->ok($product->toArray());
    }

    public function store(Request $request): Response
    {
        $this->negotiator->assertJsonContentTypeIfHasBody($request);
        $dto = $this->validator->validateCreateProduct($request->json());
        $product = $this->createProduct->execute($dto);

        return $this->responseFactory->created($product->toArray());
    }
}
