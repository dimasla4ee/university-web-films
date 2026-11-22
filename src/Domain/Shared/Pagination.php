<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Shared;

/**
 * Нормализованное значение постраничного вывода.
 */
final readonly class Pagination
{
    public function __construct(
        public int $page,
        public int $perPage,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
