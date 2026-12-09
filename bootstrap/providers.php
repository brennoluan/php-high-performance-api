<?php

declare(strict_types=1);

use App\Application\Validators\RequestValidator;
use App\Core\Container\Container;
use App\Core\Contracts\CacheInterface;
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
use App\Core\Support\Env;
use App\Domain\Enums\UserRole;
use App\Domain\Interfaces\OrderRepositoryInterface;
use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Infrastructure\Cache\RedisCache;
use App\Infrastructure\Cache\RedisRateLimiter;
use App\Infrastructure\Database\DatabaseManager;
use App\Infrastructure\Http\AsyncHttpClient;
use App\Infrastructure\Logging\JsonLogger;
use App\Infrastructure\Repositories\CachedProductRepository;
use App\Infrastructure\Repositories\CachedUserRepository;
use App\Infrastructure\Repositories\PdoOrderRepository;
use App\Infrastructure\Repositories\PdoProductRepository;
use App\Infrastructure\Repositories\PdoUserRepository;
use App\Infrastructure\Security\JwtTokenService;
use App\Infrastructure\Security\PasswordHasher;
use App\Presentation\Middleware\AuthenticationMiddleware;
use App\Presentation\Middleware\AuthorizationMiddleware;
use App\Presentation\Middleware\RateLimitMiddleware;
use App\Runtime\Database\ConnectionPool;
use App\Runtime\Database\DirectPdoPool;
use App\Runtime\Database\PdoPoolInterface;
use App\Runtime\Metrics\InMemoryMetricsStorage;
use App\Runtime\Metrics\MetricsStorageInterface;
use App\Runtime\Metrics\PrometheusMetricsRegistry;
use App\Runtime\Redis\DirectRedisPool;
use App\Runtime\Redis\RedisPool;
use App\Runtime\Redis\RedisPoolInterface;
use App\Runtime\Swoole\CoroutineManager;
use App\Runtime\Swoole\SynchronousRunner;
use Psr\Log\LoggerInterface;

return static function (Container $container, Config $config, ?MetricsStorageInterface $metricsStorage = null): void {
    $container->instance(Config::class, $config);

    // Core services
    $container->singleton(SerializerInterface::class, static fn (): SerializerInterface => new JsonSerializer());
    $container->singleton(ResponseFactory::class, static fn (): ResponseFactory => new ResponseFactory());
    $container->singleton(ContentNegotiator::class, static fn (): ContentNegotiator => new ContentNegotiator());
    $container->singleton(RouterInterface::class, static fn (): RouterInterface => new Router());
    $container->singleton(RequestValidator::class, static fn (): RequestValidator => new RequestValidator());
    $container->singleton(PasswordHasher::class, static fn (): PasswordHasher => new PasswordHasher());
    $container->singleton(AsyncHttpClient::class, static fn (): AsyncHttpClient => new AsyncHttpClient());

    $container->singleton(
        ConcurrencyRunnerInterface::class,
        static fn (): ConcurrencyRunnerInterface => extension_loaded('openswoole') && Env::string('APP_RUNTIME') === 'openswoole'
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

    // Metrics
    $storage = $metricsStorage ?? new InMemoryMetricsStorage();
    $container->instance(MetricsStorageInterface::class, $storage);
    $container->singleton(
        MetricsRegistryInterface::class,
        static fn (ContainerInterface $c): MetricsRegistryInterface => new PrometheusMetricsRegistry(
            $c->make(MetricsStorageInterface::class),
        ),
    );

    // Connection Pools (per-worker coroutine pools in OpenSwoole, direct pools in PHP-FPM/CLI)
    $container->singleton(PdoPoolInterface::class, static function (ContainerInterface $c): PdoPoolInterface {
        $cfg = $c->make(Config::class);
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg->string('database.host', 'mysql'),
            $cfg->int('database.port', 3306),
            $cfg->string('database.database', 'high_perf_api'),
            $cfg->string('database.charset', 'utf8mb4'),
        );
        $username = $cfg->string('database.username', 'api_user');
        $password = $cfg->string('database.password', '');

        if (extension_loaded('openswoole') && Env::string('APP_RUNTIME') === 'openswoole') {
            return new ConnectionPool(
                dsn: $dsn,
                username: $username,
                password: $password,
                maxSize: $cfg->int('database.pool.size', 16),
                acquireTimeoutSeconds: $cfg->float('database.pool.timeout', 3.0),
                maxIdleSeconds: $cfg->int('database.pool.max_idle_time', 60),
                maxLifetimeSeconds: $cfg->int('database.pool.max_lifetime', 1800),
                metrics: $c->make(MetricsRegistryInterface::class),
            );
        }

        return new DirectPdoPool($dsn, $username, $password);
    });

    $container->singleton(RedisPoolInterface::class, static function (ContainerInterface $c): RedisPoolInterface {
        $cfg = $c->make(Config::class);
        $host = $cfg->string('redis.host', 'redis');
        $port = $cfg->int('redis.port', 6379);
        $password = $cfg->string('redis.password', '');
        $database = $cfg->int('redis.database', 0);

        if (extension_loaded('openswoole') && Env::string('APP_RUNTIME') === 'openswoole') {
            return new RedisPool(
                host: $host,
                port: $port,
                password: $password,
                database: $database,
                maxSize: $cfg->int('redis.pool.size', 16),
                acquireTimeoutSeconds: $cfg->float('redis.pool.timeout', 2.0),
                maxIdleSeconds: $cfg->int('redis.pool.max_idle_time', 60),
            );
        }

        return new DirectRedisPool(
            host: $host,
            port: $port,
            password: $password,
            database: $database,
            timeoutSeconds: $cfg->float('redis.timeout', 2.0),
        );
    });

    // Infrastructure services
    $container->singleton(DatabaseManager::class, static function (ContainerInterface $c): DatabaseManager {
        $cfg = $c->make(Config::class);

        return new DatabaseManager(
            pool: $c->make(PdoPoolInterface::class),
            metrics: $c->make(MetricsRegistryInterface::class),
            logger: $c->make(LoggerInterface::class),
            slowQueryMs: $cfg->float('database.slow_query_ms', 100.0),
        );
    });

    $container->singleton(RedisCache::class, static fn (ContainerInterface $c): RedisCache => new RedisCache(
        pool: $c->make(RedisPoolInterface::class),
        metrics: $c->make(MetricsRegistryInterface::class),
    ));

    $container->singleton(CacheInterface::class, static fn (ContainerInterface $c): CacheInterface => $c->make(RedisCache::class));

    $container->singleton(RedisRateLimiter::class, static fn (ContainerInterface $c): RedisRateLimiter => new RedisRateLimiter(
        pool: $c->make(RedisPoolInterface::class),
    ));

    $container->singleton(JwtTokenService::class, static function (ContainerInterface $c): JwtTokenService {
        $cfg = $c->make(Config::class);
        $secret = $cfg->string('security.jwt.secret', '');
        if ($secret === '') {
            $secret = Env::string('JWT_SECRET', 'development-fallback-secret-key-not-for-prod');
        }

        return new JwtTokenService(
            secret: $secret,
            issuer: $cfg->string('security.jwt.issuer', 'php-high-performance-api'),
            ttlSeconds: $cfg->int('security.jwt.ttl', 3600),
        );
    });

    // Repositories (with cache-aside decorators)
    $container->singleton(UserRepositoryInterface::class, static function (ContainerInterface $c): UserRepositoryInterface {
        $cfg = $c->make(Config::class);
        $pdoRepo = new PdoUserRepository($c->make(DatabaseManager::class));
        $userCache = $c->make(RedisCache::class)->forNamespace('users');

        return new CachedUserRepository(
            inner: $pdoRepo,
            cache: $userCache,
            ttlSeconds: $cfg->int('redis.default_ttl', 60),
        );
    });

    $container->singleton(ProductRepositoryInterface::class, static function (ContainerInterface $c): ProductRepositoryInterface {
        $cfg = $c->make(Config::class);
        $pdoRepo = new PdoProductRepository($c->make(DatabaseManager::class));
        $productCache = $c->make(RedisCache::class)->forNamespace('products');

        return new CachedProductRepository(
            inner: $pdoRepo,
            cache: $productCache,
            ttlSeconds: $cfg->int('redis.default_ttl', 60),
        );
    });

    $container->singleton(OrderRepositoryInterface::class, static fn (ContainerInterface $c): OrderRepositoryInterface => new PdoOrderRepository(
        $c->make(DatabaseManager::class),
    ));

    // Middleware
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

    $container->singleton(AuthenticationMiddleware::class, static fn (ContainerInterface $c): AuthenticationMiddleware => new AuthenticationMiddleware(
        $c->make(JwtTokenService::class),
    ));

    $container->singleton(AuthorizationMiddleware::class, static fn (): AuthorizationMiddleware => new AuthorizationMiddleware([
        UserRole::ADMIN,
    ]));

    $container->singleton(RateLimitMiddleware::class, static function (ContainerInterface $c): RateLimitMiddleware {
        $cfg = $c->make(Config::class);

        return new RateLimitMiddleware(
            limiter: $c->make(RedisRateLimiter::class),
            enabled: $cfg->bool('security.rate_limit.enabled', true),
            maxRequests: $cfg->int('security.rate_limit.max_requests', 120),
            windowSeconds: $cfg->int('security.rate_limit.window_seconds', 60),
        );
    });
};
