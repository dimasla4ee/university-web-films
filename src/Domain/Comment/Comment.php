<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Comment;

use DateTimeImmutable;

final readonly class Comment
{
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_HIDDEN    = 'hidden';
    public const STATUS_PENDING   = 'pending';

    public function __construct(
        public int $id,
        public int $movieId,
        public int $userId,
        public string $body,
        public string $status,
        public ?string $authorName,
        public ?string $movieTitle,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public function isOwnedBy(int $userId): bool
    {
        return $this->userId === $userId;
    }

    public function isVisible(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'         => $this->id,
            'movie_id'   => $this->movieId,
            'movie_title' => $this->movieTitle,
            'user_id'    => $this->userId,
            'author'     => $this->authorName,
            'body'       => $this->body,
            'status'     => $this->status,
            'created_at' => $this->createdAt->format(DATE_ATOM),
            'updated_at' => $this->updatedAt->format(DATE_ATOM),
        ];
    }
}
