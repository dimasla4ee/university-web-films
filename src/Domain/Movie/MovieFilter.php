<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Movie;

/**
 * Критерии поиска и сортировки каталога.
 * Сам объект ничего не валидирует — валидация выполняется в MovieService,
 * чтобы репозиторий оставался «тонким» и подменяемым в тестах.
 */
final readonly class MovieFilter
{
    /**
     * @param array<int, string> $allowedSort Поля, по которым разрешена сортировка
     */
    public function __construct(
        public ?string $search = null,
        public ?string $genre = null,
        public int $page = 1,
        public int $perPage = 10,
        public string $sort = 'title',
        public string $direction = 'asc',
        public array $allowedSort = ['title', 'year', 'rating', 'created_at', 'comments_count'],
    ) {
    }

    public static function empty(): self
    {
        return new self();
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function sortIsAllowed(): bool
    {
        return in_array($this->sort, $this->allowedSort, true)
            && in_array(strtolower($this->direction), ['asc', 'desc'], true);
    }
}
