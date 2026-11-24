<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Logging;

/**
 * Вырезает из контекста журнала потенциальные секреты.
 * Журнал не должен содержать пароли, хеши, токены, cookie и Authorization.
 */
final class SensitiveDataFilter
{
    private const SENSITIVE = [
        'password', 'password_hash', 'password_confirm', 'current_password', 'new_password',
        'token', 'csrf', 'csrf_token', 'authorization', 'cookie', 'secret', 'app_key',
        'api_key', 'session_id', 'x-csrf-token', 'idempotency-key',
    ];

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function clean(array $context, int $depth = 0): array
    {
        if ($depth > 5) {
            return ['_truncated' => true];
        }

        $result = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(strtolower(str_replace(['-', '_'], '_', $key)), self::SENSITIVE, true)) {
                $result[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $result[$key] = self::clean($value, $depth + 1);
                continue;
            }
            if (is_object($value)) {
                $result[$key] = get_class($value);
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }
}
