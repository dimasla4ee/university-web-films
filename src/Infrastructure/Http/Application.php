<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

use Filmoteka\Application\Exception\NotFoundHttpMethodException;
use Filmoteka\Application\Exception\NotFoundException;
use Filmoteka\Infrastructure\Controller\ApiController;
use Filmoteka\Infrastructure\Controller\WebController;
use Filmoteka\Infrastructure\Support\Config;
use Filmoteka\Infrastructure\Support\RequestId;
use Throwable;

/**
 * Ядро приложения: маршрутизация, сквозные заголовки безопасности,
 * единый обработчик исключений.
 *
 * Маршруты HTML и API разделены по префиксу: API не зависит от шаблонов,
 * а HTML-интерфейс — от формата JSON.
 */
final class Application
{
    private readonly Router $router;

    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
        private readonly bool $debug = false,
    ) {
        $this->router = new Router();
        $this->registerRoutes();
    }

    public function handle(Request $request): Response
    {
        RequestId::set($request->header('x-request-id') !== null
            ? preg_replace('/[^A-Za-z0-9\-]/', '', (string) $request->header('x-request-id')) ?: RequestId::generate()
            : RequestId::generate());

        try {
            $handler = $this->router->match($request);
            if ($handler === null) {
                $allowed = $this->router->allowedMethods($request->path);
                if ($allowed !== []) {
                    throw new NotFoundHttpMethodException($allowed);
                }
                throw new NotFoundException('Страница не найдена');
            }

            $response = $handler();
        } catch (Throwable $e) {
            /** @var ExceptionHandler $handler */
            $handler = $this->container->get(ExceptionHandler::class);
            $response = $handler->handle($e, $request);
            if ($e instanceof NotFoundHttpMethodException) {
                $response = $response->withHeaders(['Allow' => implode(', ', $e->allowed())]);
            }
        }

        return $this->withSecurityHeaders($response);
    }

    /** Отправка ответа в SAPI. */
    public function send(Response $response): void
    {
        $response->send();
    }

    /**
     * Сквозные заголовки безопасности (CSP настроен в работе № 4, доп. задание).
     */
    private function withSecurityHeaders(Response $response): Response
    {
        $csp = "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
            . "script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'";

        return $response->withHeaders([
            'X-Content-Type-Options'  => 'nosniff',
            'X-Frame-Options'         => 'DENY',
            'Referrer-Policy'         => 'same-origin',
            'Permissions-Policy'      => 'geolocation=(), microphone=(), camera=()',
            'Content-Security-Policy' => $csp,
            'X-Request-Id'            => RequestId::current(),
        ]);
    }

    private function registerRoutes(): void
    {
        $web = fn (): WebController => $this->container->get(WebController::class);
        $api = fn (): ApiController => $this->container->get(ApiController::class);

        // --- HTML ---
        $this->router->get('/', static fn (Request $r): Response => $web()->catalog($r));
        $this->router->get('/movies/{id:int}', static fn (Request $r, array $p): Response => $web()->show($r, (int) $p['id']));
        $this->router->get('/posters/{name}', static fn (Request $r, array $p): Response => $web()->poster($r, (string) $p['name']));

        $this->router->get('/login', static fn (): Response => $web()->loginForm());
        $this->router->post('/login', static fn (Request $r): Response => $web()->login($r));
        $this->router->get('/register', static fn (): Response => $web()->registerForm());
        $this->router->post('/register', static fn (Request $r): Response => $web()->register($r));
        $this->router->post('/logout', static fn (Request $r): Response => $web()->logout($r));
        $this->router->get('/profile', static fn (): Response => $web()->profile());

        $this->router->post('/movies/{id:int}/comments', static fn (Request $r, array $p): Response => $web()->storeComment($r, (int) $p['id']));
        $this->router->post('/movies/{id:int}/rate', static fn (Request $r, array $p): Response => $web()->rate($r, (int) $p['id']));
        $this->router->post('/comments/{id:int}/delete', static fn (Request $r, array $p): Response => $web()->deleteComment($r, (int) $p['id']));

        // --- JSON API v1 ---
        $this->router->get('/api/v1/movies', static fn (Request $r): Response => $api()->index($r));
        $this->router->post('/api/v1/movies', static fn (Request $r): Response => $api()->store($r));
        $this->router->get('/api/v1/movies/{id:int}', static fn (Request $r, array $p): Response => $api()->show($r, (int) $p['id']));
        $this->router->patch('/api/v1/movies/{id:int}', static fn (Request $r, array $p): Response => $api()->update($r, (int) $p['id']));
        $this->router->put('/api/v1/movies/{id:int}', static fn (Request $r, array $p): Response => $api()->update($r, (int) $p['id']));
        $this->router->delete('/api/v1/movies/{id:int}', static fn (Request $r, array $p): Response => $api()->destroy($r, (int) $p['id']));

        $this->router->get('/api/v1/movies/{id:int}/comments', static fn (Request $r, array $p): Response => $api()->comments($r, (int) $p['id']));
        $this->router->post('/api/v1/movies/{id:int}/comments', static fn (Request $r, array $p): Response => $api()->storeComment($r, (int) $p['id']));
        $this->router->patch('/api/v1/comments/{id:int}', static fn (Request $r, array $p): Response => $api()->updateComment($r, (int) $p['id']));
        $this->router->delete('/api/v1/comments/{id:int}', static fn (Request $r, array $p): Response => $api()->destroyComment($r, (int) $p['id']));

        $this->router->post('/api/v1/movies/{id:int}/rating', static fn (Request $r, array $p): Response => $api()->rate($r, (int) $p['id']));

        $this->router->post('/api/v1/auth/login', static fn (Request $r): Response => $api()->login($r));
        $this->router->post('/api/v1/auth/register', static fn (Request $r): Response => $api()->register($r));
        $this->router->post('/api/v1/auth/logout', static fn (Request $r): Response => $api()->logout($r));
        $this->router->get('/api/v1/me', static fn (Request $r): Response => $api()->me($r));

        // --- служебное ---
        $this->router->get('/health', function (): Response {
            return Response::json(['status' => 'ok', 'version' => $this->config->string('app.version')]);
        });
    }
}
