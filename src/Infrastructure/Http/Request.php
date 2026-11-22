<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

/**
 * Неизменяемое представление HTTP-запроса.
 *
 * Входные данные не «санитизируются» на входе: экранирование выполняется
 * по месту вывода (см. View::e()), подготовленные выражения — на уровне SQL.
 */
final class Request
{
    /** @param array<string, mixed> $query @param array<string, mixed> $post @param array<string, mixed> $files @param array<string, string> $headers */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post,
        public readonly array $files,
        public readonly array $headers,
        public readonly string $rawBody,
        public readonly string $ip,
        public readonly bool $secure,
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';
        $path = '/' . ltrim($path, '/');
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($headers['x-forwarded-proto'] ?? '') === 'https';

        return new self(
            method: $method,
            path: $path,
            query: $_GET,
            post: $_POST,
            files: $_FILES,
            headers: $headers,
            rawBody: (string) file_get_contents('php://input'),
            ip: (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            secure: $secure,
        );
    }

    /**
     * Конструктор для тестов.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        string $rawBody = '',
        array $headers = [],
        string $ip = '127.0.0.1',
        bool $secure = false,
    ): self {
        return new self(strtoupper($method), $path, $query, $post, [], $headers, $rawBody, $ip, $secure);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function wantsJson(): bool
    {
        $accept = $this->header('accept') ?? '';

        return $this->isApi() || str_contains($accept, 'application/json');
    }

    public function bearerToken(): ?string
    {
        $authorization = $this->header('authorization') ?? '';
        if (preg_match('/^Bearer\s+([A-Za-z0-9_\-\.]{20,200})$/i', $authorization, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * Тело запроса как массив: JSON (для API) либо данные формы.
     *
     * @return array<string, mixed>
     */
    public function input(): array
    {
        $contentType = $this->header('content-type') ?? '';
        if (str_contains($contentType, 'application/json')) {
            if ($this->rawBody === '') {
                return [];
            }
            $decoded = json_decode($this->rawBody, true, 32, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        }

        return $this->post;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function isSafe(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }
}
