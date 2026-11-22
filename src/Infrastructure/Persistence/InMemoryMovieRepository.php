<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

use Filmoteka\Application\Exception\NotFoundException;
use Filmoteka\Domain\Movie\Genre;
use Filmoteka\Domain\Movie\Movie;
use Filmoteka\Domain\Movie\MovieDraft;
use Filmoteka\Domain\Movie\MovieFilter;
use Filmoteka\Domain\Movie\MovieRepositoryInterface;
use Filmoteka\Domain\Shared\Page;
use RuntimeException;

/**
 * In-memory реализация репозитория для модульных тестов (доп. задание работы № 1).
 *
 * Позволяет тестировать MovieService без MySQL: тесты быстрые и не требуют
 * внешней инфраструктуры. Поведение (поиск, пагинация, сортировка, ошибки)
 * повторяет PDO-реализацию.
 */
final class InMemoryMovieRepository implements MovieRepositoryInterface
{
    /** @var array<int, Movie> */
    private array $movies = [];

    /** @var array<int, Genre> */
    private array $genres = [];

    /** @var array<int, array<int, int>> movieId => genreIds */
    private array $movieGenres = [];

    /** Флаг «репозиторий сломан» для негативного теста обработки ошибок. */
    private bool $failing = false;

    private int $nextId = 1;

    public function withGenres(Genre ...$genres): self
    {
        foreach ($genres as $genre) {
            $this->genres[$genre->id] = $genre;
        }

        return $this;
    }

    public function failOnNextCall(bool $failing = true): self
    {
        $this->failing = $failing;

        return $this;
    }

    public function add(Movie $movie): self
    {
        $this->movies[$movie->id] = $movie;
        $this->nextId = max($this->nextId, $movie->id + 1);

        return $this;
    }

    public function search(MovieFilter $filter): Page
    {
        $this->guard();

        $items = array_values(array_filter(
            $this->movies,
            function (Movie $movie) use ($filter): bool {
                if ($filter->search !== null && $filter->search !== '') {
                    $needle = mb_strtolower($filter->search);
                    $haystack = mb_strtolower($movie->title . ' ' . ($movie->description ?? ''));
                    if (!str_contains($haystack, $needle)) {
                        return false;
                    }
                }
                if ($filter->genre !== null && $filter->genre !== '') {
                    $slugs = array_map(static fn (Genre $g): string => $g->slug, $movie->genres);
                    $names = array_map(static fn (Genre $g): string => $g->name, $movie->genres);
                    if (!in_array($filter->genre, $slugs, true) && !in_array($filter->genre, $names, true)) {
                        return false;
                    }
                }

                return true;
            }
        ));

        usort($items, static function (Movie $a, Movie $b) use ($filter): int {
            $result = match ($filter->sort) {
                'year'           => ($a->year ?? 0) <=> ($b->year ?? 0),
                'rating'         => ($a->averageRating ?? 0) <=> ($b->averageRating ?? 0),
                'created_at'     => strcmp($a->createdAt, $b->createdAt),
                'comments_count' => $a->commentsCount <=> $b->commentsCount,
                default          => strcmp($a->title, $b->title),
            };

            return strtoupper($filter->direction) === 'DESC' ? -$result : $result;
        });

        $total = count($items);
        $page = array_slice($items, $filter->offset(), $filter->perPage);

        return new Page($page, $total, $filter->page, $filter->perPage);
    }

    public function findById(int $id): ?Movie
    {
        $this->guard();

        return $this->movies[$id] ?? null;
    }

    public function findBySlug(string $slug): ?Movie
    {
        $this->guard();
        foreach ($this->movies as $movie) {
            if ($movie->slug === $slug) {
                return $movie;
            }
        }

        return null;
    }

    public function create(MovieDraft $draft): Movie
    {
        $this->guard();
        $id = $this->nextId++;
        $movie = new Movie(
            id: $id,
            title: $draft->title,
            slug: 'slug-' . $id,
            description: $draft->description,
            year: $draft->year,
            durationMinutes: $draft->durationMinutes,
            posterPath: $draft->posterPath,
            averageRating: null,
            ratingsCount: 0,
            commentsCount: 0,
            genres: $this->genresByIds($draft->genreIds),
            createdAt: date('Y-m-d H:i:s'),
        );
        $this->movies[$id] = $movie;
        $this->movieGenres[$id] = $draft->genreIds;

        return $movie;
    }

    public function update(int $id, MovieDraft $draft): Movie
    {
        $this->guard();
        $current = $this->movies[$id] ?? throw new NotFoundException('Фильм не найден');
        $movie = new Movie(
            id: $id,
            title: $draft->title,
            slug: $current->slug,
            description: $draft->description,
            year: $draft->year,
            durationMinutes: $draft->durationMinutes,
            posterPath: $draft->posterPath ?? $current->posterPath,
            averageRating: $current->averageRating,
            ratingsCount: $current->ratingsCount,
            commentsCount: $current->commentsCount,
            genres: $this->genresByIds($draft->genreIds),
            createdAt: $current->createdAt,
            updatedAt: date('Y-m-d H:i:s'),
        );
        $this->movies[$id] = $movie;
        $this->movieGenres[$id] = $draft->genreIds;

        return $movie;
    }

    public function delete(int $id): bool
    {
        $this->guard();
        if (!isset($this->movies[$id])) {
            return false;
        }
        unset($this->movies[$id], $this->movieGenres[$id]);

        return true;
    }

    public function exists(int $id): bool
    {
        return isset($this->movies[$id]);
    }

    public function refreshAggregates(int $movieId): void
    {
        // В памяти агрегаты не считаются: тесты сервисов работают с готовыми значениями.
    }

    public function genres(): array
    {
        return array_values($this->genres);
    }

    public function genresOf(int $movieId): array
    {
        return $this->genresByIds($this->movieGenres[$movieId] ?? []);
    }

    /** @param array<int, int> $ids @return array<int, Genre> */
    private function genresByIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (isset($this->genres[$id])) {
                $result[] = $this->genres[$id];
            }
        }

        return $result;
    }

    private function guard(): void
    {
        if ($this->failing) {
            throw new RuntimeException('Смоделированный сбой репозитория');
        }
    }
}
