<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

use DateTimeImmutable;
use Filmoteka\Application\Exception\NotFoundException;
use Filmoteka\Domain\Comment\Comment;
use Filmoteka\Domain\Comment\CommentRepositoryInterface;
use Filmoteka\Domain\Shared\Page;

final class PdoCommentRepository implements CommentRepositoryInterface
{
    private const SELECT = 'SELECT c.id, c.movie_id, c.user_id, c.body, c.status, c.created_at, c.updated_at,
                                   u.username, u.display_name, m.title AS movie_title
                              FROM comments c
                              JOIN users u ON u.id = c.user_id
                              JOIN movies m ON m.id = c.movie_id';

    public function __construct(private readonly Database $db)
    {
    }

    public function forMovie(int $movieId, int $page, int $perPage, bool $includeHidden = false): Page
    {
        $statusCondition = $includeHidden ? '' : " AND c.status = 'published'";

        $total = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM comments c WHERE c.movie_id = :movie_id' . $statusCondition,
            ['movie_id' => $movieId]
        );

        $rows = $this->db->select(
            self::SELECT . ' WHERE c.movie_id = :movie_id' . $statusCondition . '
              ORDER BY c.created_at DESC, c.id DESC
              LIMIT :limit OFFSET :offset',
            [
                'movie_id' => $movieId,
                'limit'    => $perPage,
                'offset'   => ($page - 1) * $perPage,
            ]
        );

        return new Page(array_map(fn (array $row): Comment => $this->hydrate($row), $rows), $total, $page, $perPage);
    }

    public function findById(int $id): ?Comment
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE c.id = :id', ['id' => $id]);

        return $row === null ? null : $this->hydrate($row);
    }

    public function create(int $movieId, int $userId, string $body): Comment
    {
        $id = $this->db->insert(
            'INSERT INTO comments (movie_id, user_id, body, status, created_at, updated_at)
             VALUES (:movie_id, :user_id, :body, :status, NOW(), NOW())',
            [
                'movie_id' => $movieId,
                'user_id'  => $userId,
                'body'     => $body,
                'status'   => Comment::STATUS_PUBLISHED,
            ]
        );

        $comment = $this->findById($id);
        if ($comment === null) {
            throw new NotFoundException('Комментарий не найден после создания');
        }

        return $comment;
    }

    public function updateBody(int $id, string $body): Comment
    {
        $this->db->execute(
            'UPDATE comments SET body = :body, updated_at = NOW() WHERE id = :id',
            ['id' => $id, 'body' => $body]
        );

        $comment = $this->findById($id);
        if ($comment === null) {
            throw new NotFoundException('Комментарий не найден');
        }

        return $comment;
    }

    public function updateStatus(int $id, string $status): void
    {
        $this->db->execute(
            'UPDATE comments SET status = :status, updated_at = NOW() WHERE id = :id',
            ['id' => $id, 'status' => $status]
        );
    }

    public function delete(int $id): bool
    {
        return $this->db->execute('DELETE FROM comments WHERE id = :id', ['id' => $id]) > 0;
    }

    public function countByUserSince(int $userId, int $seconds): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM comments WHERE user_id = :user_id AND created_at >= (NOW() - INTERVAL :seconds SECOND)',
            ['user_id' => $userId, 'seconds' => $seconds]
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Comment
    {
        return new Comment(
            id: (int) $row['id'],
            movieId: (int) $row['movie_id'],
            userId: (int) $row['user_id'],
            body: (string) $row['body'],
            status: (string) $row['status'],
            authorName: $row['display_name'] !== null && $row['display_name'] !== ''
                ? (string) $row['display_name']
                : (string) $row['username'],
            movieTitle: $row['movie_title'] !== null ? (string) $row['movie_title'] : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
