<?php

declare(strict_types=1);

/**
 * Загрузка переменных окружения из .env без внешних зависимостей.
 * Секреты хранятся только в .env (исключён из Git), в репозитории — .env.example.
 */
function filmoteka_load_env(string $file): void
{
    if (!is_file($file)) {
        return;
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
        $key = trim($key);
        $value = trim($value);
        if ($key === '') {
            continue;
        }
        if (preg_match('/^"(.*)"$/', $value, $m) === 1 || preg_match("/^'(.*)'$/", $value, $m) === 1) {
            $value = $m[1];
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

/**
 * Типизированное чтение переменной окружения.
 */
function filmoteka_env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        $value = $_ENV[$key] ?? null;
    }
    if ($value === null || $value === '') {
        return $default;
    }

    return (string) $value;
}

function filmoteka_env_int(string $key, int $default): int
{
    $value = filmoteka_env($key);

    return $value === null ? $default : (int) $value;
}

function filmoteka_env_bool(string $key, bool $default): bool
{
    $value = filmoteka_env($key);

    return $value === null ? $default : in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
}
