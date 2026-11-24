<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Cache;

/**
 * Файловый кэш без внешних зависимостей (Redis в дополнительном задании подключается
 * как альтернативная реализация того же интерфейса).
 *
 * Значение сериализуется, ключ хешируется, поэтому имена файлов безопасны.
 */
final class FileCache implements CacheInterface
{
    public function __construct(private readonly string $directory)
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }
    }

    public function get(string $key): mixed
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        /** @var array{expires: int, value: string}|null $payload */
        $payload = @unserialize($raw, ['allowed_classes' => true]);
        if (!is_array($payload) || !isset($payload['expires'], $payload['value'])) {
            return null;
        }
        if ($payload['expires'] !== 0 && $payload['expires'] < time()) {
            @unlink($file);

            return null;
        }

        return unserialize($payload['value'], ['allowed_classes' => true]);
    }

    public function set(string $key, mixed $value, int $ttl): void
    {
        $payload = [
            'expires' => $ttl > 0 ? time() + $ttl : 0,
            'value'   => serialize($value),
        ];
        // Атомарная запись: временный файл + rename, чтобы не читать «полуфайл».
        $tmp = $this->path($key) . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, serialize($payload), LOCK_EX);
        rename($tmp, $this->path($key));
    }

    public function delete(string $key): void
    {
        @unlink($this->path($key));
    }

    public function invalidatePrefix(string $prefix): void
    {
        $index = $this->indexFile($prefix);
        if (!is_file($index)) {
            return;
        }
        $keys = unserialize((string) file_get_contents($index), ['allowed_classes' => false]);
        if (is_array($keys)) {
            foreach ($keys as $key) {
                $this->delete((string) $key);
            }
        }
        @unlink($index);
    }

    public function remember(string $key, int $ttl, callable $producer): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }

        $value = $producer();
        $this->set($key, $value, $ttl);
        $this->track($key);

        return $value;
    }

    public function clear(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function track(string $key): void
    {
        $prefix = $this->prefixOf($key);
        $index = $this->indexFile($prefix);
        $keys = is_file($index) ? (array) unserialize((string) file_get_contents($index), ['allowed_classes' => false]) : [];
        $keys[$key] = $key;
        file_put_contents($index, serialize(array_values($keys)), LOCK_EX);
    }

    private function prefixOf(string $key): string
    {
        $parts = explode(':', $key);

        return $parts[0] . ':' . ($parts[1] ?? '');
    }

    private function indexFile(string $prefix): string
    {
        return $this->directory . '/_index_' . md5($prefix) . '.ser';
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.cache';
    }
}
