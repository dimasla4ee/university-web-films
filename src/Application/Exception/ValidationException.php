<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

/**
 * 422 — данные не прошли серверную валидацию.
 */
final class ValidationException extends AppException
{
    /** @param array<string, string> $errors поле => сообщение */
    public function __construct(array $errors, string $message = 'Данные не прошли проверку')
    {
        parent::__construct($message, 422, 'validation_failed', ['errors' => $errors]);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->details()['errors'] ?? [];
    }
}
