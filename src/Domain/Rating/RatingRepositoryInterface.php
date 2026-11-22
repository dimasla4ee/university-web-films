<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Rating;

interface RatingRepositoryInterface
{
    public const MIN_SCORE = 1;
    public const MAX_SCORE = 10;

    /**
     * Атомарный upsert оценки: одна оценка на пару (user_id, movie_id).
     * Реализуется через INSERT ... ON DUPLICATE KEY UPDATE в транзакции.
     */
    public function rate(int $movieId, int $userId, int $score): float;

    public function scoreOf(int $movieId, int $userId): ?int;

    /** @return array{average: float|null, count: int} */
    public function aggregates(int $movieId): array;
}
