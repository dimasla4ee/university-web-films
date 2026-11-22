<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

/**
 * 409 — конфликт состояния (например, повторная оценка/дубль уникального поля).
 */
final class ConflictException extends AppException
{
    public function __construct(string $message = 'Конфликт состояния ресурса')
    {
        parent::__construct($message, 409, 'conflict');
    }
}
