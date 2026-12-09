<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Http\Request;
use App\Core\Http\Response;

interface RequestHandlerInterface
{
    public function handle(Request $request): Response;
}
