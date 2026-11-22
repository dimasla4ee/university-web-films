<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

/**
 * 401 — пользователь не аутентифицирован.
 */
final class UnauthorizedException extends AppException
{
    public function __construct(string $message = 'Требуется аутентификация')
    {
        parent::__construct($message, 401, 'unauthorized');
    }
}
