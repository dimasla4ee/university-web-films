<?php
/**
 * Карточка фильма + комментарии + оценка.
 * @var callable $e
 * @var \Filmoteka\Domain\Movie\Movie $movie
 * @var \Filmoteka\Domain\Shared\Page $comments
 * @var \Filmoteka\Domain\User\User|null $user
 * @var string $csrf
 * @var int|null $myRating
 */
$content = (function () use ($e, $movie, $comments, $user, $csrf, $myRating): string {
    ob_start(); ?>
    <article class="movie">
        <div class="movie-head">
            <div class="poster large">
                <?php if ($movie->posterPath !== null): ?>
                    <img src="/posters/<?= $e(basename($movie->posterPath)) ?>" alt="Постер фильма «<?= $e($movie->title) ?>»">
                <?php else: ?>
                    <span class="poster-placeholder"><?= $e(mb_substr($movie->title, 0, 1)) ?></span>
                <?php endif; ?>
            </div>
            <div>
                <h1><?= $e($movie->title) ?></h1>
                <p class="meta">
                    <?= $movie->year !== null ? (int) $movie->year : 'год не указан' ?> ·
                    <?= (int) $movie->durationMinutes ?> мин ·
                    рейтинг <strong><?= $movie->averageRating !== null ? $e(number_format($movie->averageRating, 1, ',', '')) : '—' ?></strong>
                    (<?= (int) $movie->ratingsCount ?> оценок)
                </p>
                <p class="genres">
                    <?php foreach ($movie->genres as $genre): ?>
                        <a class="tag" href="/?genre=<?= $e($genre->slug) ?>"><?= $e($genre->name) ?></a>
                    <?php endforeach; ?>
                </p>
                <p class="description"><?= $e($movie->description ?? 'Описание отсутствует.') ?></p>

                <?php if ($user !== null): ?>
                    <form method="post" action="/movies/<?= (int) $movie->id ?>/rate" class="rating-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                        <label for="score">Ваша оценка (1–10):</label>
                        <select name="score" id="score">
                            <?php for ($score = 1; $score <= 10; $score++): ?>
                                <option value="<?= $score ?>" <?= $myRating === $score ? 'selected' : '' ?>><?= $score ?></option>
                            <?php endfor; ?>
                        </select>
                        <button type="submit"><?= $myRating === null ? 'Оценить' : 'Изменить оценку' ?></button>
                    </form>
                <?php else: ?>
                    <p class="muted"><a href="/login">Войдите</a>, чтобы поставить оценку или оставить комментарий.</p>
                <?php endif; ?>
            </div>
        </div>

        <section id="comments" class="comments">
            <h2>Комментарии (<?= (int) $comments->total ?>)</h2>

            <?php if ($user !== null): ?>
                <form method="post" action="/movies/<?= (int) $movie->id ?>/comments" class="comment-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <textarea name="body" rows="3" maxlength="2000" required placeholder="Ваш отзыв (3–2000 символов)"></textarea>
                    <button type="submit">Отправить</button>
                </form>
            <?php endif; ?>

            <?php if ($comments->items === []): ?>
                <p class="empty">Комментариев пока нет.</p>
            <?php else: ?>
                <ul class="comment-list">
                    <?php foreach ($comments->items as $comment): ?>
                        <li class="comment <?= $comment->isVisible() ? '' : 'hidden-comment' ?>">
                            <div class="comment-head">
                                <strong><?= $e($comment->authorName) ?></strong>
                                <time datetime="<?= $e($comment->createdAt->format(DATE_ATOM)) ?>"><?= $e($comment->createdAt->format('d.m.Y H:i')) ?></time>
                                <?php if (!$comment->isVisible()): ?><span class="tag tag-hidden">скрыт</span><?php endif; ?>
                            </div>
                            <p class="comment-body"><?= nl2br($e($comment->body)) ?></p>
                            <?php if ($user !== null && ($user->id === $comment->userId || $user->isStaff())): ?>
                                <form method="post" action="/comments/<?= (int) $comment->id ?>/delete" class="inline">
                                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                    <button type="submit" class="link danger">Удалить</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($comments->totalPages() > 1): ?>
                <nav class="pager">
                    <?php for ($i = 1; $i <= $comments->totalPages(); $i++): ?>
                        <?php if ($i === $comments->page): ?>
                            <span class="current"><?= $i ?></span>
                        <?php else: ?>
                            <a href="/movies/<?= (int) $movie->id ?>?page=<?= $i ?>#comments"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        </section>
    </article>
    <?php return (string) ob_get_clean();
})();

require __DIR__ . '/../layouts/main.php';
