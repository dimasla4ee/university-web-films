<?php

declare(strict_types=1);

namespace Filmoteka\Tests\Support;

use Filmoteka\Infrastructure\Http\Request;

/**
 * Помощник для интеграционных тестов HTTP-слоя.
 *
 * Тесты выполняются «в процессе»: Application::handle() получает
 * синтезированный Request и возвращает Response. Это позволяет проверять
 * маршруты, статусы, заголовки и тело ответа без запуска веб-сервера,
 * но с реальной БД и реальными сервисами.
 */
final class HttpTestClient
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function request(
        string $method,
        string $path,
        array $query = [],
        array $payload = [],
        array $headers = [],
        string $ip = '127.0.0.1',
    ): \Filmoteka\Infrastructure\Http\Response {
        $body = '';
        if ($payload !== []) {
            $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE);
            $headers['content-type'] = 'application/json';
        }
        $headers['accept'] = 'application/json';

        $boot = require dirname(__DIR__, 2) . '/src/bootstrap.php';
        /** @var \Filmoteka\Infrastructure\Http\Application $app */
        $app = $boot['application'];

        $request = Request::create($method, $path, $query, [], $body, $headers, $ip);

        return $app->handle($request);
    }

    public static function app(): \Filmoteka\Infrastructure\Http\Application
    {
        $boot = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $boot['application'];
    }

    /** @return array<string, mixed> */
    public static function json(\Filmoteka\Infrastructure\Http\Response $response): array
    {
        return $response->decoded() ?? [];
    }
}
