<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Comment;

use Filmoteka\Domain\Shared\Page;

interface CommentRepositoryInterface
{
    /**
     * Комментарии фильма (только опубликованные — для публичной части).
     *
     * @return Page<Comment>
     */
    public function forMovie(int $movieId, int $page, int $perPage, bool $includeHidden = false): Page;

    public function findById(int $id): ?Comment;

    public function create(int $movieId, int $userId, string $body): Comment;

    public function updateBody(int $id, string $body): Comment;

    public function updateStatus(int $id, string $status): void;

    public function delete(int $id): bool;

    /**
     * Количество комментариев пользователя за период (для rate limit).
     */
    public function countByUserSince(int $userId, int $seconds): int;
}
