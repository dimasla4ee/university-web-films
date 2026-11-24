<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Security;

use Filmoteka\Application\Exception\AccessDeniedException;

/**
 * CSRF-защита для запросов с cookie-аутентификацией.
 *
 * Правило: любой небезопасный метод (POST/PUT/PATCH/DELETE) требует заголовок
 * X-CSRF-Token или поле формы _csrf с токеном текущей сессии.
 * Для API с токенной аутентификацией CSRF не применяется (нет cookie-контекста),
 * но проверка токена остаётся обязательной.
 */
final class CsrfGuard
{
    public function __construct(private readonly SessionManager $session)
    {
    }

    public function assertValid(?string $token): void
    {
        if (!$this->session->validateCsrf($token)) {
            throw new AccessDeniedException('CSRF-токен отсутствует или недействителен');
        }
    }
}
