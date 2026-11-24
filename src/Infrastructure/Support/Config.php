<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Support;

/**
 * Неизменяемый контейнер конфигурации с доступом по точечному пути.
 */
final class Config
{
    /** @param array<string, mixed> $items */
    public function __construct(private readonly array $items)
    {
    }

    public static function fromFile(string $file): self
    {
        /** @var array<string, mixed> $data */
        $data = require $file;

        return new self($data);
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $node = $this->items;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($node) || !array_key_exists($segment, $node)) {
                return $default;
            }
            $node = $node[$segment];
        }

        return $node;
    }

    public function int(string $path, int $default = 0): int
    {
        $value = $this->get($path, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function string(string $path, string $default = ''): string
    {
        $value = $this->get($path, $default);

        return is_string($value) ? $value : $default;
    }

    public function bool(string $path, bool $default = false): bool
    {
        $value = $this->get($path, $default);

        return is_bool($value) ? $value : $default;
    }

    /** @param array<int, string> $default @return array<int, string> */
    public function stringList(string $path, array $default = []): array
    {
        $value = $this->get($path, $default);
        if (!is_array($value)) {
            return $default;
        }

        return array_values(array_filter(array_map('strval', $value), static fn (string $v): bool => $v !== ''));
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->items;
    }

    public function path(string $name): string
    {
        return $this->string('paths.' . $name);
    }
}
