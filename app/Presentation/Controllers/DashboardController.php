<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Application\Actions\GetConcurrentDashboardAction;
use App\Application\Actions\GetDashboardAction;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;

final readonly class DashboardController
{
    public function __construct(
        private GetDashboardAction $sequentialAction,
        private GetConcurrentDashboardAction $concurrentAction,
        private ResponseFactory $responseFactory,
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->responseFactory->ok($this->sequentialAction->execute());
    }

    public function concurrent(Request $request): Response
    {
        return $this->responseFactory->ok($this->concurrentAction->execute());
    }
}
