<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Cache;

/**
 * Заглушка кэша для тестов и окружений, где кэш отключён.
 */
final class NullCache implements CacheInterface
{
    public function get(string $key): mixed
    {
        return null;
    }

    public function set(string $key, mixed $value, int $ttl): void
    {
    }

    public function delete(string $key): void
    {
    }

    public function invalidatePrefix(string $prefix): void
    {
    }

    public function remember(string $key, int $ttl, callable $producer): mixed
    {
        return $producer();
    }
}
