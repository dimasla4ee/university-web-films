<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Shared;

/**
 * Результат постраничной выборки: элементы + метаданные.
 *
 * @template T
 */
final readonly class Page
{
    /**
     * @param array<int, T> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }

    public function totalPages(): int
    {
        return $this->perPage > 0 ? (int) ceil($this->total / $this->perPage) : 0;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->totalPages();
    }

    public function hasPrev(): bool
    {
        return $this->page > 1;
    }

    /** @return array<string, int> */
    public function meta(): array
    {
        return [
            'page'        => $this->page,
            'per_page'    => $this->perPage,
            'total'       => $this->total,
            'total_pages' => $this->totalPages(),
        ];
    }
}
