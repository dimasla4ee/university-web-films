<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Movie;

/**
 * Сущность фильма. Хранит только данные и правила, не знает о БД и HTTP.
 */
final readonly class Movie
{
    public const MIN_YEAR = 1888;
    public const MAX_YEAR = 2100;

    /**
     * @param array<int, Genre> $genres
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public ?string $description,
        public ?int $year,
        public int $durationMinutes,
        public ?string $posterPath,
        public ?float $averageRating,
        public int $ratingsCount,
        public int $commentsCount,
        public array $genres,
        public string $createdAt,
        public ?string $updatedAt = null,
    ) {
    }

    public function isRated(): bool
    {
        return $this->ratingsCount > 0 && $this->averageRating !== null;
    }

    /** @return array<string, mixed> HTML/представление для карточки */
    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'title'           => $this->title,
            'slug'            => $this->slug,
            'description'     => $this->description,
            'year'            => $this->year,
            'duration_minutes' => $this->durationMinutes,
            'poster_path'     => $this->posterPath,
            'average_rating'  => $this->averageRating,
            'ratings_count'   => $this->ratingsCount,
            'comments_count'  => $this->commentsCount,
            'genres'          => array_map(static fn (Genre $g): array => $g->toArray(), $this->genres),
            'created_at'      => $this->createdAt,
            'updated_at'      => $this->updatedAt,
        ];
    }
}
