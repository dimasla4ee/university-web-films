<?php
/**
 * Каталог: поиск, фильтр по жанру, сортировка, пагинация.
 * @var callable $e
 * @var \Filmoteka\Domain\Shared\Page $page
 * @var \Filmoteka\Domain\Movie\MovieFilter $filter
 * @var array<int, \Filmoteka\Domain\Movie\Genre> $genres
 * @var \Filmoteka\Domain\User\User|null $user
 */
$content = (function () use ($e, $page, $filter, $genres, $user): string {
    ob_start(); ?>
    <section class="hero">
        <h1>Каталог фильмов</h1>
        <p class="muted">Найдено: <?= (int) $page->total ?> · страница <?= (int) $page->page ?> из <?= max(1, $page->totalPages()) ?></p>
    </section>

    <form method="get" action="/" class="filters" role="search">
        <input type="search" name="search" value="<?= $e($filter->search) ?>" placeholder="Поиск по названию и описанию" maxlength="100">
        <select name="genre">
            <option value="">Все жанры</option>
            <?php foreach ($genres as $genre): ?>
                <option value="<?= $e($genre->slug) ?>" <?= $filter->genre === $genre->slug ? 'selected' : '' ?>><?= $e($genre->name) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="sort">
            <?php foreach (['title' => 'По названию', 'year' => 'По году', 'rating' => 'По рейтингу', 'comments_count' => 'По комментариям'] as $value => $label): ?>
                <option value="<?= $e($value) ?>" <?= $filter->sort === $value ? 'selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="direction">
            <option value="asc" <?= $filter->direction === 'asc' ? 'selected' : '' ?>>По возрастанию</option>
            <option value="desc" <?= $filter->direction === 'desc' ? 'selected' : '' ?>>По убыванию</option>
        </select>
        <button type="submit">Найти</button>
    </form>

    <?php if ($page->items === []): ?>
        <p class="empty">По вашему запросу ничего не найдено. Попробуйте изменить условия поиска.</p>
    <?php else: ?>
        <ul class="grid">
            <?php foreach ($page->items as $movie): ?>
                <li class="card">
                    <a href="/movies/<?= (int) $movie->id ?>" class="card-link">
                        <div class="poster">
                            <?php if ($movie->posterPath !== null): ?>
                                <img src="/posters/<?= $e(basename($movie->posterPath)) ?>" alt="Постер фильма «<?= $e($movie->title) ?>»">
                            <?php else: ?>
                                <span class="poster-placeholder"><?= $e(mb_substr($movie->title, 0, 1)) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2><?= $e($movie->title) ?></h2>
                        <p class="meta">
                            <?= $movie->year !== null ? (int) $movie->year : '—' ?> ·
                            <?= (int) $movie->durationMinutes ?> мин ·
                            <span class="rating"><?= $movie->averageRating !== null ? $e(number_format($movie->averageRating, 1, ',', '')) : '—' ?></span>
                            <span class="muted">(<?= (int) $movie->ratingsCount ?>)</span>
                        </p>
                        <p class="genres">
                            <?php foreach ($movie->genres as $genre): ?>
                                <span class="tag"><?= $e($genre->name) ?></span>
                            <?php endforeach; ?>
                        </p>
                        <p class="muted small">Комментариев: <?= (int) $movie->commentsCount ?></p>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($page->totalPages() > 1): ?>
        <nav class="pager" aria-label="Постраничная навигация">
            <?php
            $query = array_filter([
                'search'    => $filter->search,
                'genre'     => $filter->genre,
                'sort'      => $filter->sort,
                'direction' => $filter->direction,
                'per_page'  => $filter->perPage,
            ], static fn ($v): bool => $v !== null && $v !== '');
            ?>
            <?php if ($page->hasPrev()): ?>
                <a href="/?<?= $e(http_build_query($query + ['page' => $page->page - 1])) ?>">← Назад</a>
            <?php endif; ?>
            <?php for ($i = max(1, $page->page - 2); $i <= min($page->totalPages(), $page->page + 2); $i++): ?>
                <?php if ($i === $page->page): ?>
                    <span class="current"><?= $i ?></span>
                <?php else: ?>
                    <a href="/?<?= $e(http_build_query($query + ['page' => $i])) ?>"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if ($page->hasNext()): ?>
                <a href="/?<?= $e(http_build_query($query + ['page' => $page->page + 1])) ?>">Вперёд →</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php return (string) ob_get_clean();
})();

require __DIR__ . '/../layouts/main.php';
