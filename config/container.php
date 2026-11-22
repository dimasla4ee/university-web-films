<?php

declare(strict_types=1);

/**
 * Сборочная фабрика зависимостей (composition root).
 *
 * Явная сборка вместо «магии»: видно, какой класс получает какие зависимости.
 * Это делает возможной подмену реализации (InMemory-репозиторий, NullCache)
 * в тестах и в консольных сценариях без изменения сервисов.
 */

use Filmoteka\Application\Service\AuthService;
use Filmoteka\Application\Service\CommentService;
use Filmoteka\Application\Service\MovieService;
use Filmoteka\Domain\Comment\CommentRepositoryInterface;
use Filmoteka\Domain\Movie\MovieRepositoryInterface;
use Filmoteka\Domain\Rating\RatingRepositoryInterface;
use Filmoteka\Domain\User\UserRepositoryInterface;
use Filmoteka\Infrastructure\Cache\CacheInterface;
use Filmoteka\Infrastructure\Cache\FileCache;
use Filmoteka\Infrastructure\Cache\NullCache;
use Filmoteka\Infrastructure\Controller\ApiController;
use Filmoteka\Infrastructure\Controller\WebController;
use Filmoteka\Infrastructure\Http\ExceptionHandler;
use Filmoteka\Infrastructure\Http\View;
use Filmoteka\Infrastructure\Logging\FileLogger;
use Filmoteka\Infrastructure\Logging\LoggerInterface;
use Filmoteka\Infrastructure\Logging\NullLogger;
use Filmoteka\Infrastructure\Persistence\CachedMovieRepository;
use Filmoteka\Infrastructure\Persistence\Database;
use Filmoteka\Infrastructure\Persistence\PdoCommentRepository;
use Filmoteka\Infrastructure\Persistence\PdoMovieRepository;
use Filmoteka\Infrastructure\Persistence\PdoRatingRepository;
use Filmoteka\Infrastructure\Persistence\PdoUserRepository;
use Filmoteka\Infrastructure\Security\CsrfGuard;
use Filmoteka\Infrastructure\Security\LoginThrottle;
use Filmoteka\Infrastructure\Security\PosterUploader;
use Filmoteka\Infrastructure\Security\RateLimiter;
use Filmoteka\Infrastructure\Security\SessionManager;
use Filmoteka\Infrastructure\Support\Config;

return static function (Config $config, array $overrides = []): array {
    $services = [];

    $services[Config::class] = static fn (): Config => $config;

    $services[Database::class] = static fn (): Database => new Database($config);

    $services[LoggerInterface::class] = static function () use ($config): LoggerInterface {
        $dir = $config->path('logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return new FileLogger($dir . '/app.log');
    };

    $services[CacheInterface::class] = static function () use ($config): CacheInterface {
        $dir = $config->path('cache');

        // Кэш можно отключить переменной окружения (например, в интеграционных тестах).
        return filmoteka_env_bool('CACHE_ENABLED', true) ? new FileCache($dir) : new NullCache();
    };

    $services[MovieRepositoryInterface::class] = static function () use ($config, &$services): MovieRepositoryInterface {
        $pdo = new PdoMovieRepository($services[Database::class]());
        if (!filmoteka_env_bool('CATALOG_CACHE_ENABLED', true)) {
            return $pdo;
        }

        return new CachedMovieRepository(
            $pdo,
            $services[CacheInterface::class](),
            $config->int('cache.catalog_ttl', 60),
            $services[LoggerInterface::class](),
        );
    };

    $services[CommentRepositoryInterface::class] = static fn (): CommentRepositoryInterface
        => new PdoCommentRepository($services[Database::class]());

    $services[RatingRepositoryInterface::class] = static fn (): RatingRepositoryInterface
        => new PdoRatingRepository($services[Database::class]());

    $services[UserRepositoryInterface::class] = static fn (): UserRepositoryInterface
        => new PdoUserRepository($services[Database::class]());

    $services[SessionManager::class] = static fn (): SessionManager
        => new SessionManager($services[UserRepositoryInterface::class](), $config);

    $services[CsrfGuard::class] = static fn (): CsrfGuard
        => new CsrfGuard($services[SessionManager::class]());

    $services[LoginThrottle::class] = static fn (): LoginThrottle
        => new LoginThrottle(
            $services[CacheInterface::class](),
            $config,
            (string) ($_SERVER['REMOTE_ADDR'] ?? null),
        );

    $services[RateLimiter::class] = static fn (): RateLimiter
        => new RateLimiter($services[CacheInterface::class](), $config);

    $services[MovieService::class] = static fn (): MovieService
        => new MovieService($services[MovieRepositoryInterface::class](), $config);

    $services[CommentService::class] = static fn (): CommentService
        => new CommentService(
            $services[CommentRepositoryInterface::class](),
            $services[MovieRepositoryInterface::class](),
            $config,
        );

    $services[AuthService::class] = static fn (): AuthService
        => new AuthService(
            $services[UserRepositoryInterface::class](),
            $services[SessionManager::class](),
            $services[LoginThrottle::class](),
            $config,
        );

    $services[PosterUploader::class] = static fn (): PosterUploader
        => new PosterUploader(
            $config->path('uploads'),
            $config->int('security.poster_max_bytes', 2097152),
            $config->stringList('security.poster_mime'),
            $services[LoggerInterface::class](),
        );

    $services[View::class] = static fn (): View => new View($config->path('views'));

    $services[ExceptionHandler::class] = static fn (): ExceptionHandler
        => new ExceptionHandler($services[LoggerInterface::class](), $config, $services[View::class]());

    $services[WebController::class] = static fn (): WebController
        => new WebController(
            $services[MovieService::class](),
            $services[CommentService::class](),
            $services[AuthService::class](),
            $services[SessionManager::class](),
            $services[CsrfGuard::class](),
            $services[View::class](),
            $config,
            $services[PosterUploader::class](),
            $services[RatingRepositoryInterface::class](),
        );

    $services[ApiController::class] = static fn (): ApiController
        => new ApiController(
            $services[MovieService::class](),
            $services[CommentService::class](),
            $services[AuthService::class](),
            $services[SessionManager::class](),
            $services[CsrfGuard::class](),
            $services[RateLimiter::class](),
            $services[CacheInterface::class](),
            $services[RatingRepositoryInterface::class](),
        );

    // Переопределения из тестов (например, InMemory-репозиторий).
    foreach ($overrides as $id => $factory) {
        $services[$id] = $factory;
    }

    return $services;
};
