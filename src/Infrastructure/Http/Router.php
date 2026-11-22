<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

/**
 * Минимальный роутер с параметрами вида {id}.
 *
 * Маршрут ищется по методу и шаблону пути; параметры приводятся к int там,
 * где это объявлено в шаблоне ({id:int}), что отсекает нечисловые ID до контроллера.
 */
final class Router
{
    /** @var array<int, array{method: string, regex: string, params: array<int, string>, handler: callable}> */
    private array $routes = [];

    /**
     * @param callable(Request, array<string, string>): Response $handler
     */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $params = [];
        $regex = preg_replace_callback(
            '/\{([a-z_]+)(?::(int))?\}/',
            static function (array $m) use (&$params): string {
                $params[] = $m[1];

                return isset($m[2]) && $m[2] === 'int' ? '(\d+)' : '([^/]+)';
            },
            $pattern
        ) ?? $pattern;

        $this->routes[] = [
            'method'  => strtoupper($method),
            'regex'   => '#^' . $regex . '$#',
            'params'  => $params,
            'handler' => $handler,
        ];
    }

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    /**
     * @return callable|null
     */
    public function match(Request $request): ?callable
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }
            if (preg_match($route['regex'], $request->path, $matches) === 1) {
                array_shift($matches);
                $params = [];
                foreach ($route['params'] as $index => $name) {
                    $params[$name] = $matches[$index] ?? '';
                }

                return static fn (): Response => $route['handler']($request, $params);
            }
        }

        return null;
    }

    /**
     * Разрешённые методы для пути (для заголовка Allow при 405).
     *
     * @return array<int, string>
     */
    public function allowedMethods(string $path): array
    {
        $methods = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path) === 1) {
                $methods[] = $route['method'];
            }
        }

        return array_values(array_unique($methods));
    }
}
