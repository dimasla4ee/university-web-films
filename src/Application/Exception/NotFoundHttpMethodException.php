<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

final class NotFoundHttpMethodException extends AppException
{
    /** @param array<int, string> $allowed */
    public function __construct(private readonly array $allowed = [])
    {
        parent::__construct('Метод не поддерживается для этого маршрута', 405, 'method_not_allowed', ['allowed' => $allowed]);
    }

    /** @return array<int, string> */
    public function allowed(): array
    {
        return $this->allowed;
    }
}
