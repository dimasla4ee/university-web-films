<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Cache;

interface CacheInterface
{
    public function get(string $key): mixed;

    public function set(string $key, mixed $value, int $ttl): void;

    public function delete(string $key): void;

    /**
     * Инвалидация по префиксу: для кэша каталога (все страницы/фильтры сразу).
     */
    public function invalidatePrefix(string $prefix): void;

    public function remember(string $key, int $ttl, callable $producer): mixed;
}
