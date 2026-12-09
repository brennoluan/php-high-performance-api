<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Exceptions\HttpException;
use App\Core\Http\HttpStatus;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ExceptionHandlerMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ResponseFactory $responseFactory,
        private LoggerInterface $logger,
        private bool $debug = false,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        try {
            return $handler->handle($request);
        } catch (HttpException $e) {
            if ($e->status->value >= 500) {
                $this->logger->error('HTTP server exception', [
                    'request_id' => $request->requestId,
                    'method' => $request->method,
                    'path' => $request->path,
                    'status' => $e->status->value,
                    'error_code' => $e->errorCode,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
            }

            return $this->responseFactory->error(
                status: $e->status,
                code: $e->errorCode,
                message: $e->getMessage(),
                requestId: $request->requestId,
                details: $e->details,
                headers: $e->headers,
            );
        } catch (Throwable $e) {
            $this->logger->error('Unhandled application exception', [
                'request_id' => $request->requestId,
                'method' => $request->method,
                'path' => $request->path,
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $details = $this->debug
                ? [
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]
                : [];

            return $this->responseFactory->error(
                status: HttpStatus::INTERNAL_SERVER_ERROR,
                code: 'internal_server_error',
                message: $this->debug ? $e->getMessage() : 'Internal server error',
                requestId: $request->requestId,
                details: $details,
            );
        }
    }
}
