<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

use Filmoteka\Application\Exception\AppException;
use Filmoteka\Application\Exception\NotFoundHttpMethodException;
use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Infrastructure\Logging\LoggerInterface;
use Filmoteka\Infrastructure\Support\Config;
use Filmoteka\Infrastructure\Support\RequestId;
use Throwable;

/**
 * Единый обработчик исключений (задание 5 работы № 1).
 *
 * Принципы:
 *  - наружу отдаётся только безопасное сообщение, код и идентификатор запроса;
 *  - трассировка, SQL, DSN, пути и секреты не попадают в ответ никогда;
 *  - подробности пишутся в журнал с тем же request_id;
 *  - JSON для /api/*, HTML-страница для остальных маршрутов.
 */
final class ExceptionHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Config $config,
        private readonly ?View $view = null,
    ) {
    }

    public function handle(Throwable $e, Request $request): Response
    {
        $status = $e instanceof AppException ? $e->statusCode() : 500;
        $code = $e instanceof AppException ? $e->errorCode() : 'internal_error';
        $message = $e instanceof AppException ? $e->getMessage() : 'Внутренняя ошибка сервера';
        $requestId = RequestId::current();

        $context = [
            'request_id' => $requestId,
            'method'     => $request->method,
            'path'       => $request->path,
            'ip'         => $request->ip,
            'status'     => $status,
            'exception'  => get_class($e),
            'message'    => $e->getMessage(),
        ];

        if ($status >= 500) {
            $context['trace'] = $e->getTraceAsString();
            $this->logger->error('Необработанная ошибка запроса', $context);
        } else {
            $this->logger->warning('Отклонённый запрос', $context);
        }

        $headers = ['X-Request-Id' => $requestId];

        if ($e instanceof RateLimitException) {
            $headers['Retry-After'] = (string) $e->retryAfter();
        }

        if ($request->wantsJson()) {
            $body = [
                'error' => [
                    'code'       => $code,
                    'message'    => $message,
                    'details'    => $e instanceof AppException ? $e->details() : (object) [],
                    'request_id' => $requestId,
                ],
            ];

            return Response::json($body, $status, $headers);
        }

        $template = match ($status) {
            404 => 'errors/404',
            403 => 'errors/403',
            401 => 'errors/401',
            429 => 'errors/429',
            422 => 'errors/422',
            default => 'errors/500',
        };

        $html = '';
        if ($this->view !== null) {
            try {
                $html = $this->view->render($template, [
                    'status'     => $status,
                    'message'    => $message,
                    'requestId'  => $requestId,
                    'title'      => 'Ошибка ' . $status,
                ]);
            } catch (Throwable) {
                $html = '';
            }
        }

        if ($html === '') {
            $html = '<!doctype html><html lang="ru"><head><meta charset="utf-8"><title>Ошибка ' . $status . '</title></head>'
                . '<body><h1>Ошибка ' . $status . '</h1><p>' . View::e($message) . '</p>'
                . '<p>Идентификатор запроса: ' . View::e($requestId) . '</p></body></html>';
        }

        return Response::html($html, $status, $headers);
    }
}
