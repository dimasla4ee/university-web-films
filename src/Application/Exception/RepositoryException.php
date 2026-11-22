<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

/**
 * 503/500 — сбой слоя хранения. Наружу отдаётся нейтральное сообщение.
 */
final class RepositoryException extends AppException
{
    public function __construct(string $message = 'Хранилище данных временно недоступно', ?\Throwable $previous = null)
    {
        parent::__construct($message, 503, 'storage_error', [], $previous);
    }
}
