<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Movie;

/**
 * Данные для создания/обновления фильма (уже прошедшие валидацию в сервисе).
 */
final readonly class MovieDraft
{
    /**
     * @param array<int, int> $genreIds
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public ?int $year,
        public int $durationMinutes,
        public array $genreIds = [],
        public ?string $posterPath = null,
    ) {
    }
}
