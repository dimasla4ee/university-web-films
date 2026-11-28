<?php

declare(strict_types=1);

namespace Filmoteka\Tests\Unit;

use Filmoteka\Application\Exception\NotFoundException;
use Filmoteka\Application\Exception\ValidationException;
use Filmoteka\Application\Service\MovieService;
use Filmoteka\Domain\Movie\Genre;
use Filmoteka\Domain\Movie\Movie;
use Filmoteka\Domain\Movie\MovieFilter;
use Filmoteka\Infrastructure\Persistence\InMemoryMovieRepository;
use Filmoteka\Infrastructure\Support\Config;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Модульные тесты MovieService на InMemory-репозитории.
 *
 * Покрывают требования работы № 1 (критерий 1): успешный поиск, пустой результат,
 * неверный ID, ошибка репозитория, недопустимая пагинация — плюс валидация фильтра,
 * сортировка и создание фильма.
 */
final class MovieServiceTest extends TestCase
{
    private InMemoryMovieRepository $movies;

    private MovieService $service;

    protected function setUp(): void
    {
        $this->movies = (new InMemoryMovieRepository())
            ->withGenres(new Genre(1, 'Драма', 'drama'), new Genre(2, 'Комедия', 'comedy'))
            ->add($this->movie(1, 'Матрица', 1999, ['Фантастика'], 9.1))
            ->add($this->movie(2, 'Амели', 2001, ['Комедия'], 8.3))
            ->add($this->movie(3, 'Сталкер', 1979, ['Драма'], 8.1));

        $this->service = new MovieService($this->movies, $this->config());
    }

    #[Test]
    public function успешный_поиск_возвращает_совпадения(): void
    {
        $page = $this->service->catalog(new MovieFilter(search: 'мат'));

        self::assertSame(1, $page->total);
        self::assertSame('Матрица', $page->items[0]->title);
        self::assertSame(1, $page->page);
    }

    #[Test]
    public function поиск_без_совпадений_возвращает_пустую_страницу(): void
    {
        $page = $this->service->catalog(new MovieFilter(search: 'нет-такого-фильма'));

        self::assertSame(0, $page->total);
        self::assertSame([], $page->items);
        self::assertSame(0, $page->totalPages());
    }

    #[Test]
    public function несуществующий_идентификатор_даёт_NotFoundException(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->movie(999);
    }

    #[Test]
    public function отрицательный_идентификатор_даёт_NotFoundException(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->movie(-5);
    }

    #[Test]
    public function ошибка_репозитория_пробрасывается_наверх(): void
    {
        $this->movies->failOnNextCall();

        $this->expectException(RuntimeException::class);
        $this->service->catalog(MovieFilter::empty());
    }

    #[Test]
    public function недопустимая_пагинация_даёт_422(): void
    {
        try {
            $this->service->buildFilter(['per_page' => 500]);
            self::fail('Ожидалось ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('per_page', $e->errors());
            self::assertSame(422, $e->statusCode());
        }
    }

    #[Test]
    public function нулевая_страница_отклоняется(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->buildFilter(['page' => 0]);
    }

    #[Test]
    public function сортировка_по_неразрешённому_полю_отклоняется(): void
    {
        try {
            $this->service->buildFilter(['sort' => 'password_hash']);
            self::fail('Ожидалось ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('sort', $e->errors());
        }
    }

    #[Test]
    public function пагинация_разбивает_результат(): void
    {
        $filter = $this->service->buildFilter(['per_page' => 2, 'page' => 2, 'sort' => 'title']);
        $page = $this->service->catalog($filter);

        self::assertSame(3, $page->total);
        self::assertSame(2, $page->totalPages());
        self::assertCount(1, $page->items);
        self::assertTrue($page->hasPrev());
        self::assertFalse($page->hasNext());
    }

    #[Test]
    public function сортировка_по_году_по_убыванию(): void
    {
        $filter = $this->service->buildFilter(['sort' => 'year', 'direction' => 'desc', 'per_page' => 10]);
        $page = $this->service->catalog($filter);

        self::assertSame(['Амели', 'Матрица', 'Сталкер'], array_map(static fn (Movie $m): string => $m->title, $page->items));
    }

    #[Test]
    public function фильтр_по_жанру_работает_по_slug(): void
    {
        $filter = $this->service->buildFilter(['genre' => 'drama', 'per_page' => 10]);
        $page = $this->service->catalog($filter);

        self::assertSame(1, $page->total);
        self::assertSame('Сталкер', $page->items[0]->title);
    }

    #[Test]
    public function создание_фильма_валидирует_поля(): void
    {
        try {
            $this->service->create(['title' => '', 'duration_minutes' => 0, 'year' => 1700]);
            self::fail('Ожидалось ValidationException');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            self::assertArrayHasKey('title', $errors);
            self::assertArrayHasKey('duration_minutes', $errors);
            self::assertArrayHasKey('year', $errors);
        }
    }

    #[Test]
    public function создание_фильма_с_неизвестным_жанром_отклоняется(): void
    {
        try {
            $this->service->create(['title' => 'Новый', 'duration_minutes' => 120, 'genre_ids' => [99]]);
            self::fail('Ожидалось ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('genre_ids', $e->errors());
        }
    }

    #[Test]
    public function создание_корректного_фильма_сохраняет_жанры(): void
    {
        $movie = $this->service->create([
            'title' => '  Новый фильм  ',
            'description' => 'Описание',
            'year' => 2020,
            'duration_minutes' => 110,
            'genre_ids' => [1, 2, 2],
        ]);

        self::assertSame('Новый фильм', $movie->title);
        self::assertCount(2, $movie->genres);
        self::assertSame(4, $this->service->catalog(MovieFilter::empty())->total);
    }

    #[Test]
    public function частичное_обновление_сохраняет_остальные_поля(): void
    {
        $updated = $this->service->update(1, ['title' => 'Матрица: перезагрузка']);

        self::assertSame('Матрица: перезагрузка', $updated->title);
        self::assertSame(1999, $updated->year);
        self::assertSame(136, $updated->durationMinutes);
    }

    #[Test]
    public function удаление_существующего_фильма(): void
    {
        $this->service->delete(2);

        $this->expectException(NotFoundException::class);
        $this->service->movie(2);
    }

    /** @param array<int, string> $genreNames */
    private function movie(int $id, string $title, int $year, array $genreNames, float $rating): Movie
    {
        return new Movie(
            id: $id,
            title: $title,
            slug: 'slug-' . $id,
            description: 'Описание ' . $title,
            year: $year,
            durationMinutes: $id === 1 ? 136 : 120,
            posterPath: null,
            averageRating: $rating,
            ratingsCount: 10,
            commentsCount: 1,
            genres: array_map(static fn (string $n): Genre => new Genre(
                $n === 'Драма' ? 1 : 2,
                $n,
                $n === 'Драма' ? 'drama' : ($n === 'Комедия' ? 'comedy' : 'sci-fi')
            ), $genreNames),
            createdAt: '2024-01-0' . $id . ' 10:00:00',
        );
    }

    private function config(): Config
    {
        return new Config([
            'pagination' => ['default_per_page' => 10, 'max_per_page' => 50],
            'security'   => ['allowed_sort' => ['title', 'year', 'rating', 'created_at', 'comments_count']],
        ]);
    }
}
