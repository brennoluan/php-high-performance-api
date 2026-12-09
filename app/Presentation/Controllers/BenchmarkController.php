<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Application\Actions\BenchmarkJsonAction;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;

final readonly class BenchmarkController
{
    public function __construct(
        private BenchmarkJsonAction $action,
        private ResponseFactory $responseFactory,
    ) {
    }

    public function json(Request $request): Response
    {
        $count = $request->queryInt('count', 100, 1, 500);

        return $this->responseFactory->ok($this->action->execute($count));
    }
}
