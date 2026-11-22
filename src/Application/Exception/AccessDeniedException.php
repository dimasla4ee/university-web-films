<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

/**
 * 403 — аутентификация пройдена, но прав недостаточно (в т.ч. IDOR).
 */
final class AccessDeniedException extends AppException
{
    public function __construct(string $message = 'Недостаточно прав для выполнения операции')
    {
        parent::__construct($message, 403, 'forbidden');
    }
}
