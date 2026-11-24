<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Support;

/**
 * Идентификатор запроса: 16 hex-символов, попадает в заголовок X-Request-Id,
 * в журнал и в текст ошибки для пользователя (без раскрытия деталей).
 */
final class RequestId
{
    private static ?string $current = null;

    public static function generate(): string
    {
        return bin2hex(random_bytes(8));
    }

    public static function set(?string $id): void
    {
        self::$current = $id;
    }

    public static function current(): string
    {
        if (self::$current === null) {
            self::$current = self::generate();
        }

        return self::$current;
    }
}
