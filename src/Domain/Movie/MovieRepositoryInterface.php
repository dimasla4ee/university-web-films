<?php

declare(strict_types=1);

namespace Filmoteka\Domain\Movie;

use Filmoteka\Domain\Shared\Page;

/**
 * Порт доступа к каталогу фильмов.
 *
 * Реализации: PDO (продакшен) и InMemory (тесты).
 * Благодаря интерфейсу сервисный слой не зависит от конкретной СУБД.
 */
interface MovieRepositoryInterface
{
    /**
     * Поиск фильмов с фильтрацией, сортировкой и пагинацией.
     *
     * @return Page<Movie>
     */
    public function search(MovieFilter $filter): Page;

    /**
     * Получение фильма по идентификатору.
     */
    public function findById(int $id): ?Movie;

    /**
     * Получение фильма по «человекочитаемому» slug.
     */
    public function findBySlug(string $slug): ?Movie;

    public function create(MovieDraft $draft): Movie;

    public function update(int $id, MovieDraft $draft): Movie;

    public function delete(int $id): bool;

    public function exists(int $id): bool;

    /**
     * Пересчёт агрегатов (средняя оценка, число оценок и комментариев)
     * после изменения связанных данных.
     */
    public function refreshAggregates(int $movieId): void;

    /** @return array<int, Genre> */
    public function genres(): array;

    /** @return array<int, Genre> */
    public function genresOf(int $movieId): array;
}
