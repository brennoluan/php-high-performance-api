<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Core\Contracts\MetricsRegistryInterface;
use App\Core\Http\HttpStatus;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;

final readonly class MetricsController
{
    public function __construct(
        private MetricsRegistryInterface $metrics,
        private ResponseFactory $responseFactory,
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->responseFactory->text(
            body: $this->metrics->renderPrometheus(),
            status: HttpStatus::OK,
            contentType: 'text/plain; version=0.0.4; charset=utf-8',
        );
    }
}
