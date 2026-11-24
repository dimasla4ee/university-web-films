<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Security;

use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Infrastructure\Cache\CacheInterface;
use Filmoteka\Infrastructure\Support\Config;

/**
 * Счётчик неудачных попыток входа (брутфорс-защита).
 *
 * Ключ — нормализованный e-mail + IP. Хранится в кэше с окном 5 минут
 * и лимитом 5 попыток; при превышении — 429 с заголовком Retry-After.
 */
final class LoginThrottle
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly Config $config,
        private readonly ?string $ip = null,
    ) {
    }

    public function assertAllowed(string $key): void
    {
        $data = $this->read($key);
        if ($data['count'] >= $this->limit()) {
            $retryAfter = max(1, $data['reset'] - time());
            throw new RateLimitException($retryAfter, 'Слишком много неудачных попыток входа. Повторите позже.');
        }
    }

    public function hit(string $key): void
    {
        $data = $this->read($key);
        $data['count']++;
        $this->cache->set($this->cacheKey($key), $data, max(1, $data['reset'] - time()));
    }

    public function clear(string $key): void
    {
        $this->cache->delete($this->cacheKey($key));
    }

    public function attempts(string $key): int
    {
        return $this->read($key)['count'];
    }

    /** @return array{count: int, reset: int} */
    private function read(string $key): array
    {
        $cached = $this->cache->get($this->cacheKey($key));
        if (is_array($cached) && isset($cached['count'], $cached['reset']) && $cached['reset'] >= time()) {
            return ['count' => (int) $cached['count'], 'reset' => (int) $cached['reset']];
        }

        return ['count' => 0, 'reset' => time() + $this->window()];
    }

    private function limit(): int
    {
        $cfg = $this->config->get('rate_limit.login', ['limit' => 5]);

        return (int) ($cfg['limit'] ?? 5);
    }

    private function window(): int
    {
        $cfg = $this->config->get('rate_limit.login', ['window' => 300]);

        return (int) ($cfg['window'] ?? 300);
    }

    private function cacheKey(string $key): string
    {
        return 'throttle:login:' . sha1(mb_strtolower($key) . '|' . ($this->ip ?? 'cli'));
    }
}
