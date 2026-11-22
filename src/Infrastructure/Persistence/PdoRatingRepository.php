<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

use Filmoteka\Application\Exception\ValidationException;
use Filmoteka\Domain\Rating\RatingRepositoryInterface;

/**
 * Оценки фильмов.
 *
 * Атомарность: INSERT ... ON DUPLICATE KEY UPDATE выполняется одним запросом,
 * уникальный индекс (user_id, movie_id) не даёт создать две оценки.
 * Пересчёт среднего и счётчика идёт в той же транзакции, что и запись оценки.
 */
final class PdoRatingRepository implements RatingRepositoryInterface
{
    public function __construct(private readonly Database $db)
    {
    }

    public function rate(int $movieId, int $userId, int $score): float
    {
        if ($score < self::MIN_SCORE || $score > self::MAX_SCORE) {
            throw new ValidationException(['score' => sprintf('Оценка должна быть в диапазоне %d–%d', self::MIN_SCORE, self::MAX_SCORE)]);
        }

        $average = $this->db->transactional(function (Database $db) use ($movieId, $userId, $score): float {
            $db->execute(
                'INSERT INTO ratings (movie_id, user_id, score, created_at, updated_at)
                 VALUES (:movie_id, :user_id, :score, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE score = VALUES(score), updated_at = NOW()',
                ['movie_id' => $movieId, 'user_id' => $userId, 'score' => $score]
            );

            $stats = $db->selectOne(
                'SELECT AVG(score) AS avg_score, COUNT(*) AS cnt FROM ratings WHERE movie_id = :movie_id',
                ['movie_id' => $movieId]
            );

            $db->execute(
                'UPDATE movies SET average_rating = :avg, ratings_count = :cnt WHERE id = :id',
                [
                    'avg' => $stats !== null ? round((float) $stats['avg_score'], 2) : null,
                    'cnt' => (int) ($stats['cnt'] ?? 0),
                    'id'  => $movieId,
                ]
            );

            return $stats !== null ? round((float) $stats['avg_score'], 2) : 0.0;
        });

        // Кэш каталога зависит от рейтинга — инвалидируем после записи.
        return $average;
    }

    public function scoreOf(int $movieId, int $userId): ?int
    {
        $value = $this->db->scalar(
            'SELECT score FROM ratings WHERE movie_id = :movie_id AND user_id = :user_id',
            ['movie_id' => $movieId, 'user_id' => $userId]
        );

        return $value === null ? null : (int) $value;
    }

    public function aggregates(int $movieId): array
    {
        $row = $this->db->selectOne(
            'SELECT AVG(score) AS average, COUNT(*) AS count FROM ratings WHERE movie_id = :movie_id',
            ['movie_id' => $movieId]
        );

        return [
            'average' => $row !== null && $row['average'] !== null ? round((float) $row['average'], 2) : null,
            'count'   => (int) ($row['count'] ?? 0),
        ];
    }
}
