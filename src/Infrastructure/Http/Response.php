<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

/**
 * HTTP-ответ. Собирается контроллерами, отправляется Application::send().
 * Ответ 204 не может содержать тело — это гарантируется здесь.
 */
final class Response
{
    /** Стандартные фразы для кодов, которые SAPI без явного указания не знает. */
    private const REASONS = [
        422 => 'Unprocessable Entity',
        429 => 'Too Many Requests',
        503 => 'Service Unavailable',
        409 => 'Conflict',
        405 => 'Method Not Allowed',
    ];

    /** @param array<string, string> $headers */
    private function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers,
    ) {
    }

    /** @param array<string, string> $headers */
    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        return new self($status, $body, $headers + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<string, mixed> $payload @param array<string, string> $headers */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($status, $body, $headers + ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** @param array<string, string> $headers */
    public static function noContent(array $headers = []): self
    {
        // 204 по RFC 9110 не содержит тела: даже пустая строка не добавляется.
        return new self(204, '', $headers);
    }

    /**
     * 304 — тело отсутствует по определению условного запроса.
     *
     * @param array<string, string> $headers
     */
    public static function notModified(array $headers = []): self
    {
        return new self(304, '', $headers);
    }

    /** @param array<string, string> $headers */
    public static function redirect(string $location, int $status = 302, array $headers = []): self
    {
        return new self($status, '', ['Location' => $location] + $headers);
    }

    /** @param array<string, string> $headers */
    public static function text(string $body, int $status = 200, array $headers = []): self
    {
        return new self($status, $body, $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<string, string> $headers */
    public static function binary(string $body, array $headers = [], int $status = 200): self
    {
        return new self($status, $body, $headers);
    }

    /** @param array<string, mixed> $data @param array<string, string> $headers */
    public static function api(array $data, int $status = 200, array $headers = []): self
    {
        return self::json(['data' => $data], $status, $headers);
    }

    /** @param array<string, string> $headers */
    public function withHeaders(array $headers): self
    {
        return new self($this->status, $this->body, $headers + $this->headers);
    }

    /** @return array<string, mixed>|null */
    public function decoded(): ?array
    {
        if ($this->body === '') {
            return null;
        }
        $data = json_decode($this->body, true);

        return is_array($data) ? $data : null;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            // Для статусов, отсутствующих в SAPI-таблице (422, 429), добавляем
            // стандартную фразу: иначе сервер пишет «Unknown Status Code».
            if (function_exists('http_response_code') && !in_array($this->status, [200, 201, 204, 301, 302, 304, 400, 401, 403, 404, 405, 409, 500, 503], true)) {
                $reason = self::REASONS[$this->status] ?? '';
                if ($reason !== '') {
                    header(sprintf('HTTP/1.1 %d %s', $this->status, $reason), true, $this->status);
                }
            }
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        if ($this->status !== 204 && $this->body !== '') {
            echo $this->body;
        }
    }
}
