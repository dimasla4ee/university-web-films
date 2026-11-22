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

/**
 * PDO-реализация каталога.
 *
 * Ключевые решения:
 *  - сортировка и направление подставляются только из «белого списка» (см. MovieFilter),
 *    поэтому в SQL не может попасть пользовательский фрагмент;
 *  - значения передаются именованными параметрами;
 *  - жанры для всей страницы загружаются одним запросом (IN (...)), что устраняет N+1:
 *    на каталог из 10 фильмов выполняется 3 запроса, а не 1 + 10.
 */
final class PdoMovieRepository implements MovieRepositoryInterface
{
    /** Карта разрешённых сортировок: псевдоним => реальное выражение SQL. */
    private const SORT_MAP = [
        'title'          => 'm.title',
        'year'           => 'm.year',
        'rating'         => 'm.average_rating',
        'created_at'     => 'm.created_at',
        'comments_count' => 'm.comments_count',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public function search(MovieFilter $filter): Page
    {
        if (!$filter->sortIsAllowed()) {
            throw new \InvalidArgumentException('Недопустимая сортировка');
        }

        [$where, $params] = $this->buildWhere($filter);

        $total = (int) $this->db->scalar(
            "SELECT COUNT(DISTINCT m.id) FROM movies m {$where}",
            $params
        );

        $orderBy = self::SORT_MAP[$filter->sort];
        $direction = strtoupper($filter->direction) === 'DESC' ? 'DESC' : 'ASC';

        $sql = "SELECT m.*
                FROM movies m
                {$where}
                ORDER BY {$orderBy} {$direction}, m.id ASC
                LIMIT :limit OFFSET :offset";

        $rows = $this->db->select($sql, $params + [
            'limit'  => $filter->perPage,
            'offset' => $filter->offset(),
        ]);

        $items = $this->hydrateMany($rows);

        return new Page($items, $total, $filter->page, $filter->perPage);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhere(MovieFilter $filter): array
    {
        $conditions = ['1 = 1'];
        $params = [];

        if ($filter->search !== null && $filter->search !== '') {
            // Поиск по названию и описанию. LIKE-шаблон формируется на сервере,
            // символы % и _ в пользовательском вводе экранируются.
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filter->search);
            // Разные плейсхолдеры для двух сравнений: нативный prepare не допускает
            // повторного использования одного имени параметра.
            $conditions[] = '(m.title LIKE :search_title OR m.description LIKE :search_description)';
            $params['search_title'] = '%' . $escaped . '%';
            $params['search_description'] = '%' . $escaped . '%';
        }

        if ($filter->genre !== null && $filter->genre !== '') {
            $conditions[] = 'EXISTS (
                SELECT 1 FROM movie_genres mg
                JOIN genres g ON g.id = mg.genre_id
                WHERE mg.movie_id = m.id AND (g.slug = :genre_slug OR g.name = :genre_name)
            )';
            $params['genre_slug'] = $filter->genre;
            $params['genre_name'] = $filter->genre;
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    public function findById(int $id): ?Movie
    {
        $row = $this->db->selectOne('SELECT m.* FROM movies m WHERE m.id = :id', ['id' => $id]);

        return $row === null ? null : $this->hydrate($row, $this->genresOf($id));
    }

    public function findBySlug(string $slug): ?Movie
    {
        $row = $this->db->selectOne('SELECT m.* FROM movies m WHERE m.slug = :slug', ['slug' => $slug]);
        if ($row === null) {
            return null;
        }

        return $this->hydrate($row, $this->genresOf((int) $row['id']));
    }

    public function create(MovieDraft $draft): Movie
    {
        $slug = $this->uniqueSlug($draft->title, null);

        $id = $this->db->insert(
            'INSERT INTO movies (title, slug, description, year, duration_minutes, poster_path, created_at, updated_at)
             VALUES (:title, :slug, :description, :year, :duration, :poster, NOW(), NOW())',
            [
                'title'       => $draft->title,
                'slug'        => $slug,
                'description' => $draft->description,
                'year'        => $draft->year,
                'duration'    => $draft->durationMinutes,
                'poster'      => $draft->posterPath,
            ]
        );

        $this->syncGenres($id, $draft->genreIds);

        $movie = $this->findById($id);
        if ($movie === null) {
            throw new NotFoundException('Фильм не найден после создания');
        }

        return $movie;
    }

    public function update(int $id, MovieDraft $draft): Movie
    {
        if ($this->findById($id) === null) {
            throw new NotFoundException('Фильм не найден');
        }

        $this->db->execute(
            'UPDATE movies
                SET title = :title,
                    description = :description,
                    year = :year,
                    duration_minutes = :duration,
                    poster_path = :poster,
                    updated_at = NOW()
              WHERE id = :id',
            [
                'id'          => $id,
                'title'       => $draft->title,
                'description' => $draft->description,
                'year'        => $draft->year,
                'duration'    => $draft->durationMinutes,
                'poster'      => $draft->posterPath,
            ]
        );

        $this->syncGenres($id, $draft->genreIds);

        $movie = $this->findById($id);
        if ($movie === null) {
            throw new NotFoundException('Фильм не найден');
        }

        return $movie;
    }

    public function delete(int $id): bool
    {
        return $this->db->execute('DELETE FROM movies WHERE id = :id', ['id' => $id]) > 0;
    }

    public function exists(int $id): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM movies WHERE id = :id', ['id' => $id]) > 0;
    }

    public function refreshAggregates(int $movieId): void
    {
        $this->db->execute(
            'UPDATE movies m
                SET m.comments_count = (SELECT COUNT(*) FROM comments c WHERE c.movie_id = m.id AND c.status = \'published\')
              WHERE m.id = :id',
            ['id' => $movieId]
        );
    }

    /** @return array<int, Genre> */
    public function genres(): array
    {
        $rows = $this->db->select('SELECT id, name, slug FROM genres ORDER BY name');

        return array_map(
            static fn (array $row): Genre => new Genre((int) $row['id'], (string) $row['name'], (string) $row['slug']),
            $rows
        );
    }

    /** @return array<int, Genre> */
    public function genresOf(int $movieId): array
    {
        $rows = $this->db->select(
            'SELECT g.id, g.name, g.slug
               FROM genres g
               JOIN movie_genres mg ON mg.genre_id = g.id
              WHERE mg.movie_id = :id
              ORDER BY g.name',
            ['id' => $movieId]
        );

        return array_map(
            static fn (array $row): Genre => new Genre((int) $row['id'], (string) $row['name'], (string) $row['slug']),
            $rows
        );
    }

    /**
     * Гидрация списка фильмов без N+1: жанры подгружаются одним запросом.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, Movie>
     */
    private function hydrateMany(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        // Один запрос на всю страницу вместо запроса на каждый фильм.
        $genreRows = $this->db->select(
            "SELECT mg.movie_id, g.id, g.name, g.slug
               FROM movie_genres mg
               JOIN genres g ON g.id = mg.genre_id
              WHERE mg.movie_id IN ({$placeholders})
              ORDER BY g.name",
            $ids
        );

        $byMovie = [];
        foreach ($genreRows as $row) {
            $byMovie[(int) $row['movie_id']][] = new Genre((int) $row['id'], (string) $row['name'], (string) $row['slug']);
        }

        return array_map(
            fn (array $row): Movie => $this->hydrate($row, $byMovie[(int) $row['id']] ?? []),
            $rows
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, Genre> $genres
     */
    private function hydrate(array $row, array $genres): Movie
    {
        return new Movie(
            id: (int) $row['id'],
            title: (string) $row['title'],
            slug: (string) $row['slug'],
            description: $row['description'] !== null ? (string) $row['description'] : null,
            year: $row['year'] !== null ? (int) $row['year'] : null,
            durationMinutes: (int) $row['duration_minutes'],
            posterPath: $row['poster_path'] !== null ? (string) $row['poster_path'] : null,
            averageRating: $row['average_rating'] !== null ? round((float) $row['average_rating'], 2) : null,
            ratingsCount: (int) $row['ratings_count'],
            commentsCount: (int) $row['comments_count'],
            genres: $genres,
            createdAt: (string) $row['created_at'],
            updatedAt: $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
        );
    }

    /** @param array<int, int> $genreIds */
    private function syncGenres(int $movieId, array $genreIds): void
    {
        $this->db->transactional(function (Database $db) use ($movieId, $genreIds): void {
            $db->execute('DELETE FROM movie_genres WHERE movie_id = :id', ['id' => $movieId]);
            foreach ($genreIds as $genreId) {
                $db->execute(
                    'INSERT INTO movie_genres (movie_id, genre_id) VALUES (:movie_id, :genre_id)',
                    ['movie_id' => $movieId, 'genre_id' => $genreId]
                );
            }
        });
    }

    private function uniqueSlug(string $title, ?int $exceptId): string
    {
        $base = $this->transliterate($title);
        $slug = $base;
        $suffix = 2;
        while (true) {
            // Именованный параметр нельзя использовать дважды при EMULATE_PREPARES=false,
            // поэтому условие исключения собирается без повторного плейсхолдера.
            $sql = $exceptId === null
                ? 'SELECT COUNT(*) FROM movies WHERE slug = :slug'
                : 'SELECT COUNT(*) FROM movies WHERE slug = :slug AND id <> :except';
            $params = $exceptId === null ? ['slug' => $slug] : ['slug' => $slug, 'except' => $exceptId];
            $exists = (int) $this->db->scalar($sql, $params);
            if ($exists === 0) {
                return $slug;
            }
            $slug = $base . '-' . $suffix;
            $suffix++;
        }
    }

    private function transliterate(string $value): string
    {
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '',
            'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', ' ' => '-',
        ];
        $slug = strtr(mb_strtolower($value), $map);
        $slug = preg_replace('/[^a-z0-9\-]+/u', '-', $slug) ?? '';
        $slug = trim(preg_replace('/-+/', '-', $slug) ?? '', '-');

        return $slug !== '' ? mb_substr($slug, 0, 190) : 'movie-' . bin2hex(random_bytes(4));
    }
}
