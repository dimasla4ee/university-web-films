<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

final class BadRequestException extends AppException
{
    public function __construct(string $message = 'Некорректный запрос')
    {
        parent::__construct($message, 400, 'bad_request');
    }
}
