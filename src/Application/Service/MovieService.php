<?php

declare(strict_types=1);

namespace Filmoteka\Application\Service;

use Filmoteka\Application\Exception\ValidationException;
use Filmoteka\Domain\Movie\Genre;
use Filmoteka\Domain\Movie\Movie;
use Filmoteka\Domain\Movie\MovieDraft;
use Filmoteka\Domain\Movie\MovieFilter;
use Filmoteka\Domain\Movie\MovieRepositoryInterface;
use Filmoteka\Domain\Shared\Page;
use Filmoteka\Infrastructure\Support\Config;

/**
 * Бизнес-правила каталога: валидация фильтра, нормализация пагинации,
 * сборка данных для карточки и создание/изменение фильмов.
 *
 * Контроллеры обращаются только к этому классу, SQL находится в репозитории.
 */
final class MovieService
{
    public function __construct(
        private readonly MovieRepositoryInterface $movies,
        private readonly Config $config,
    ) {
    }

    /**
     * Нормализует «сырые» параметры запроса в доменный фильтр.
     * Недопустимые значения не ломают приложение, а дают 422 либо безопасный дефолт.
     *
     * @param array<string, mixed> $query
     */
    public function buildFilter(array $query): MovieFilter
    {
        $maxPerPage = $this->config->int('pagination.max_per_page', 50);
        $defaultPerPage = $this->config->int('pagination.default_per_page', 10);
        $allowedSort = $this->config->stringList('security.allowed_sort');

        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        $perPage = filter_var($query['per_page'] ?? $defaultPerPage, FILTER_VALIDATE_INT);

        $errors = [];
        if ($page === false || $page < 1) {
            $errors['page'] = 'Параметр page должен быть целым числом ≥ 1';
            $page = 1;
        }
        if ($perPage === false || $perPage < 1 || $perPage > $maxPerPage) {
            $errors['per_page'] = sprintf('Параметр per_page должен быть целым числом от 1 до %d', $maxPerPage);
            $perPage = $defaultPerPage;
        }
        // Ограничение «не больше 50» — жёсткое: 51 не «срезается» молча, а отклоняется.

        $sort = is_string($query['sort'] ?? null) ? (string) $query['sort'] : 'title';
        $direction = strtolower(is_string($query['direction'] ?? null) ? (string) $query['direction'] : 'asc');
        if (!in_array($sort, $allowedSort, true)) {
            $errors['sort'] = 'Сортировка разрешена только по полям: ' . implode(', ', $allowedSort);
            $sort = 'title';
            $direction = 'asc';
        }
        if (!in_array($direction, ['asc', 'desc'], true)) {
            $errors['direction'] = 'Параметр direction должен быть asc или desc';
            $direction = 'asc';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $search = trim(mb_substr((string) ($query['search'] ?? ''), 0, 100));
        $genre = trim(mb_substr((string) ($query['genre'] ?? ''), 0, 50));

        return new MovieFilter(
            search: $search !== '' ? $search : null,
            genre: $genre !== '' ? $genre : null,
            page: $page,
            perPage: $perPage,
            sort: $sort,
            direction: $direction,
            allowedSort: $allowedSort,
        );
    }

    /** @return Page<Movie> */
    public function catalog(MovieFilter $filter): Page
    {
        return $this->movies->search($filter);
    }

    /**
     * Карточка фильма. Отсутствие записи — доменное исключение, а не null,
     * чтобы контроллер не «забыл» вернуть 404.
     */
    public function movie(int $id): Movie
    {
        if ($id < 1) {
            throw new \Filmoteka\Application\Exception\NotFoundException('Фильм не найден');
        }

        $movie = $this->movies->findById($id);
        if ($movie === null) {
            throw new \Filmoteka\Application\Exception\NotFoundException('Фильм не найден');
        }

        return $movie;
    }

    public function movieBySlug(string $slug): Movie
    {
        $movie = $this->movies->findBySlug($slug);
        if ($movie === null) {
            throw new \Filmoteka\Application\Exception\NotFoundException('Фильм не найден');
        }

        return $movie;
    }

    /** @return array<int, Genre> */
    public function genres(): array
    {
        return $this->movies->genres();
    }

    /**
     * Создание фильма из «сырых» данных.
     *
     * @param array<string, mixed> $input
     */
    public function create(array $input): Movie
    {
        return $this->movies->create($this->validateDraft($input));
    }

    /**
     * Частичное обновление: PATCH меняет только переданные поля,
     * остальные берутся из текущей записи.
     *
     * @param array<string, mixed> $input
     */
    public function update(int $id, array $input): Movie
    {
        $current = $this->movie($id);
        $merged = [
            'title'            => $input['title'] ?? $current->title,
            'description'      => array_key_exists('description', $input) ? $input['description'] : $current->description,
            'year'             => $input['year'] ?? $current->year,
            'duration_minutes' => $input['duration_minutes'] ?? $current->durationMinutes,
            'genre_ids'        => $input['genre_ids'] ?? array_map(static fn (Genre $g): int => $g->id, $current->genres),
            'poster_path'      => $current->posterPath,
        ];

        return $this->movies->update($id, $this->validateDraft($merged));
    }

    public function delete(int $id): void
    {
        $this->movie($id);
        $this->movies->delete($id);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function validateDraft(array $input): MovieDraft
    {
        $validator = new Validator($input);
        $validator
            ->required('title', 'Название')
            ->stringLength('title', 'Название', 1, 200)
            ->stringLength('description', 'Описание', 0, 5000)
            ->intRange('year', 'Год', Movie::MIN_YEAR, Movie::MAX_YEAR)
            ->intRange('duration_minutes', 'Длительность', 1, 600)
            ->required('duration_minutes', 'Длительность');

        $year = $input['year'] ?? null;
        if ($year !== null && $year !== '') {
            $currentYear = (int) date('Y') + 5;
            $validator->custom('year', (int) $year <= $currentYear, sprintf('Год не может быть больше %d', $currentYear));
        }

        $genreIds = $input['genre_ids'] ?? [];
        if (!is_array($genreIds)) {
            $validator->custom('genre_ids', false, 'Список жанров должен быть массивом идентификаторов');
            $genreIds = [];
        }
        $genreIds = array_values(array_unique(array_filter(array_map('intval', $genreIds), static fn (int $v): bool => $v > 0)));
        $known = array_map(static fn (Genre $g): int => $g->id, $this->movies->genres());
        $unknown = array_diff($genreIds, $known);
        if ($unknown !== []) {
            $validator->custom('genre_ids', false, 'Неизвестные жанры: ' . implode(', ', $unknown));
        }

        $validator->failIfInvalid();

        return new MovieDraft(
            title: trim((string) $input['title']),
            description: isset($input['description']) && trim((string) $input['description']) !== ''
                ? trim((string) $input['description'])
                : null,
            year: $year !== null && $year !== '' ? (int) $year : null,
            durationMinutes: (int) $input['duration_minutes'],
            genreIds: $genreIds,
            posterPath: isset($input['poster_path']) ? (string) $input['poster_path'] : null,
        );
    }
}
