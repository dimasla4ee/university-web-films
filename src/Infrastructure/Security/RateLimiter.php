<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Security;

use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Infrastructure\Cache\CacheInterface;
use Filmoteka\Infrastructure\Support\Config;

/**
 * Общий ограничитель частоты по «корзинам» (token bucket с фиксированным окном).
 * Применяется к API (запросов в минуту) и публикации комментариев.
 */
final class RateLimiter
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly Config $config,
    ) {
    }

    public function attempt(string $bucket, string $identity, ?int $limit = null, ?int $window = null): void
    {
        $limit ??= $this->config->int('rate_limit.api.limit', 120);
        $window ??= $this->config->int('rate_limit.api.window', 60);

        $key = 'ratelimit:' . $bucket . ':' . sha1($identity);
        $data = $this->cache->get($key);
        if (!is_array($data) || ($data['reset'] ?? 0) < time()) {
            $data = ['count' => 0, 'reset' => time() + $window];
        }

        $data['count']++;

        if ($data['count'] > $limit) {
            $this->cache->set($key, $data, max(1, $data['reset'] - time()));
            throw new RateLimitException(max(1, $data['reset'] - time()));
        }

        $this->cache->set($key, $data, max(1, $data['reset'] - time()));
    }

    public function remaining(string $bucket, string $identity, ?int $limit = null): int
    {
        $limit ??= $this->config->int('rate_limit.api.limit', 120);
        $key = 'ratelimit:' . $bucket . ':' . sha1($identity);
        $data = $this->cache->get($key);
        $used = is_array($data) && ($data['reset'] ?? 0) >= time() ? (int) $data['count'] : 0;

        return max(0, $limit - $used);
    }
}
