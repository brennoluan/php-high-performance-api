<?php

declare(strict_types=1);

use App\Core\Container\Container;
use App\Core\Contracts\ConcurrencyRunnerInterface;
use App\Core\Contracts\ContainerInterface;
use App\Core\Contracts\MetricsRegistryInterface;
use App\Core\Contracts\RouterInterface;
use App\Core\Contracts\SerializerInterface;
use App\Core\Http\ContentNegotiator;
use App\Core\Http\ResponseFactory;
use App\Core\Middleware\CorsMiddleware;
use App\Core\Middleware\ExceptionHandlerMiddleware;
use App\Core\Middleware\MetricsMiddleware;
use App\Core\Middleware\RequestIdMiddleware;
use App\Core\Middleware\RequestLoggingMiddleware;
use App\Core\Middleware\SecurityHeadersMiddleware;
use App\Core\Routing\Router;
use App\Core\Serialization\JsonSerializer;
use App\Core\Support\Config;
use App\Infrastructure\Logging\JsonLogger;
use App\Runtime\Metrics\InMemoryMetricsStorage;
use App\Runtime\Metrics\MetricsStorageInterface;
use App\Runtime\Metrics\PrometheusMetricsRegistry;
use App\Runtime\Swoole\CoroutineManager;
use App\Runtime\Swoole\SynchronousRunner;
use Psr\Log\LoggerInterface;

return static function (Container $container, Config $config, ?MetricsStorageInterface $metricsStorage = null): void {
    $container->instance(Config::class, $config);

    $container->singleton(SerializerInterface::class, static fn (): SerializerInterface => new JsonSerializer());
    $container->singleton(ResponseFactory::class, static fn (): ResponseFactory => new ResponseFactory());
    $container->singleton(ContentNegotiator::class, static fn (): ContentNegotiator => new ContentNegotiator());
    $container->singleton(RouterInterface::class, static fn (): RouterInterface => new Router());
    $container->singleton(
        ConcurrencyRunnerInterface::class,
        static fn (): ConcurrencyRunnerInterface => extension_loaded('openswoole') && PHP_SAPI === 'cli'
            ? new CoroutineManager()
            : new SynchronousRunner(),
    );

    $container->singleton(LoggerInterface::class, static function (ContainerInterface $c): LoggerInterface {
        $cfg = $c->make(Config::class);
        $silent = $cfg->string('app.env') === 'testing';

        return new JsonLogger(
            minLevel: $cfg->string('logging.level', 'info'),
            stream: $cfg->string('logging.stream', 'php://stdout'),
            silent: $silent,
        );
    });

    $storage = $metricsStorage ?? new InMemoryMetricsStorage();
    $container->instance(MetricsStorageInterface::class, $storage);

    $container->singleton(
        MetricsRegistryInterface::class,
        static fn (ContainerInterface $c): MetricsRegistryInterface => new PrometheusMetricsRegistry(
            $c->make(MetricsStorageInterface::class),
        ),
    );

    $container->singleton(RequestIdMiddleware::class, static fn (): RequestIdMiddleware => new RequestIdMiddleware());
    $container->singleton(SecurityHeadersMiddleware::class, static fn (): SecurityHeadersMiddleware => new SecurityHeadersMiddleware());

    $container->singleton(ExceptionHandlerMiddleware::class, static function (ContainerInterface $c): ExceptionHandlerMiddleware {
        $cfg = $c->make(Config::class);

        return new ExceptionHandlerMiddleware(
            responseFactory: $c->make(ResponseFactory::class),
            logger: $c->make(LoggerInterface::class),
            debug: $cfg->bool('app.debug', false),
        );
    });

    $container->singleton(CorsMiddleware::class, static function (ContainerInterface $c): CorsMiddleware {
        $cfg = $c->make(Config::class);
        $rawOrigins = $cfg->get('security.cors.allowed_origins', ['*']);
        $origins = [];
        if (is_array($rawOrigins)) {
            foreach ($rawOrigins as $item) {
                if (is_string($item) && $item !== '') {
                    $origins[] = $item;
                }
            }
        }

        return new CorsMiddleware(allowedOrigins: $origins !== [] ? $origins : ['*']);
    });

    $container->singleton(RequestLoggingMiddleware::class, static function (ContainerInterface $c): RequestLoggingMiddleware {
        $cfg = $c->make(Config::class);

        return new RequestLoggingMiddleware(
            logger: $c->make(LoggerInterface::class),
            enabled: $cfg->bool('logging.log_requests', true),
        );
    });

    $container->singleton(MetricsMiddleware::class, static function (ContainerInterface $c): MetricsMiddleware {
        $cfg = $c->make(Config::class);

        return new MetricsMiddleware(
            metrics: $c->make(MetricsRegistryInterface::class),
            enabled: $cfg->bool('metrics.enabled', true),
        );
    });
};
