<?php

declare(strict_types=1);

namespace Filmoteka\Application\Service;

use Filmoteka\Application\Exception\AccessDeniedException;
use Filmoteka\Application\Exception\NotFoundException;
use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Application\Exception\UnauthorizedException;
use Filmoteka\Domain\Comment\Comment;
use Filmoteka\Domain\Comment\CommentRepositoryInterface;
use Filmoteka\Domain\Movie\MovieRepositoryInterface;
use Filmoteka\Domain\Shared\Page;
use Filmoteka\Domain\User\User;
use Filmoteka\Infrastructure\Support\Config;

/**
 * Бизнес-правила комментариев и модерации.
 *
 * Владение ресурсом проверяется на сервере по данным БД, а не по скрытой кнопке
 * в интерфейсе: IDOR закрывается здесь, в одном месте для HTML и API.
 */
final class CommentService
{
    public const BODY_MIN = 3;
    public const BODY_MAX = 2000;

    public function __construct(
        private readonly CommentRepositoryInterface $comments,
        private readonly MovieRepositoryInterface $movies,
        private readonly Config $config,
    ) {
    }

    /** @return Page<Comment> */
    public function forMovie(int $movieId, int $page, int $perPage, bool $includeHidden = false): Page
    {
        if ($this->movies->findById($movieId) === null) {
            throw new NotFoundException('Фильм не найден');
        }

        $perPage = max(1, min($perPage, $this->config->int('pagination.max_per_page', 50)));
        $page = max(1, $page);

        return $this->comments->forMovie($movieId, $page, $perPage, $includeHidden);
    }

    public function comment(int $id): Comment
    {
        $comment = $this->comments->findById($id);
        if ($comment === null) {
            throw new NotFoundException('Комментарий не найден');
        }

        return $comment;
    }

    public function create(User $author, int $movieId, string $body): Comment
    {
        $limit = $this->config->get('rate_limit.comment', ['limit' => 10, 'window' => 300]);
        $window = (int) ($limit['window'] ?? 300);
        $max = (int) ($limit['limit'] ?? 10);
        $recent = $this->comments->countByUserSince($author->id, $window);
        if ($recent >= $max) {
            throw new RateLimitException($window, 'Превышен лимит публикации комментариев');
        }

        $body = $this->validateBody($body);

        if ($this->movies->findById($movieId) === null) {
            throw new NotFoundException('Фильм не найден');
        }

        $comment = $this->comments->create($movieId, $author->id, $body);
        $this->movies->refreshAggregates($movieId);

        return $comment;
    }

    /**
     * Редактирование: автор либо модератор.
     */
    public function update(User $actor, int $commentId, string $body): Comment
    {
        $comment = $this->comment($commentId);
        $this->assertMayModify($actor, $comment);
        $body = $this->validateBody($body);

        $updated = $this->comments->updateBody($commentId, $body);

        return $updated;
    }

    public function delete(User $actor, int $commentId): void
    {
        $comment = $this->comment($commentId);
        $this->assertMayModify($actor, $comment);

        $this->comments->delete($commentId);
        $this->movies->refreshAggregates($comment->movieId);
    }

    /**
     * Журналируемая модерация: скрыть/восстановить комментарий.
     */
    public function moderate(User $actor, int $commentId, string $status): Comment
    {
        if (!$actor->isStaff()) {
            throw new AccessDeniedException('Модерация доступна модератору или администратору');
        }
        if (!in_array($status, [Comment::STATUS_PUBLISHED, Comment::STATUS_HIDDEN], true)) {
            throw new \Filmoteka\Application\Exception\ValidationException(['status' => 'Допустимо: published, hidden']);
        }

        $this->comment($commentId);
        $this->comments->updateStatus($commentId, $status);
        $comment = $this->comment($commentId);
        $this->movies->refreshAggregates($comment->movieId);

        return $comment;
    }

    /**
     * Правило: изменять комментарий может его автор или сотрудник (модератор/админ).
     */
    public function assertMayModify(User $actor, Comment $comment): void
    {
        if ($actor->id === $comment->userId || $actor->isStaff()) {
            return;
        }

        throw new AccessDeniedException('Можно изменять только собственные комментарии');
    }

    private function validateBody(string $body): string
    {
        $body = trim($body);
        $validator = new Validator(['body' => $body]);
        $validator
            ->required('body', 'Комментарий')
            ->stringLength('body', 'Комментарий', self::BODY_MIN, self::BODY_MAX);
        $validator->failIfInvalid();

        // HTML в комментариях не храним: вывод экранируется, теги удаляются заранее.
        return trim(strip_tags($body));
    }
}
