<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

use RuntimeException;

/**
 * Простейший сервис-локатор с ленивой инициализацией и мемоизацией.
 *
 * Сервисы получают зависимости через конструктор; контейнер используется только
 * на границе приложения (точка входа, маршрутизация). Это осознанно «скучный»
 * вариант DI без рефлексии — код зависимостей виден целиком в config/container.php.
 */
final class Container
{
    /** @var array<string, callable(): mixed> */
    private array $factories;

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @param array<string, callable(): mixed> $factories */
    public function __construct(array $factories)
    {
        $this->factories = $factories;
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (!isset($this->factories[$id])) {
            throw new RuntimeException('Сервис не зарегистрирован: ' . $id);
        }

        $instance = $this->factories[$id]();
        $this->instances[$id] = $instance;

        return $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || array_key_exists($id, $this->instances);
    }

    /** Подмена сервиса в тестах. */
    public function set(string $id, mixed $instance): void
    {
        $this->instances[$id] = $instance;
    }
}
