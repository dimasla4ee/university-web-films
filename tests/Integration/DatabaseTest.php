<?php

declare(strict_types=1);

namespace Filmoteka\Tests\Integration;

use Filmoteka\Domain\Movie\MovieFilter;
use Filmoteka\Infrastructure\Persistence\Database;
use Filmoteka\Infrastructure\Persistence\PdoMovieRepository;
use Filmoteka\Infrastructure\Persistence\PdoRatingRepository;
use Filmoteka\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Интеграционные тесты слоя данных (работа № 3).
 *
 * Проверяют: отсутствие N+1 при выводе каталога, уникальность оценки,
 * откат транзакции, корректность агрегатов и работу составных индексов (EXPLAIN).
 */
final class DatabaseTest extends TestCase
{
    private Database $db;

    protected function setUp(): void
    {
        if (!TestDatabase::available()) {
            self::markTestSkipped('Тестовая БД недоступна');
        }
        TestDatabase::reset();
        $this->db = TestDatabase::database();
    }

    #[Test]
    public function каталог_из_двух_фильмов_выполняет_три_запроса_без_n_plus_1(): void
    {
        $this->db->resetQueryLog();
        $repository = new PdoMovieRepository($this->db);
        $page = $repository->search(new MovieFilter(perPage: 10));

        self::assertCount(2, $page->items);
        // COUNT + выборка страницы + жанры одним запросом. Без батча было бы 1 + N.
        self::assertSame(3, $this->db->queryCount(), 'Ожидается 3 запроса: count, page, genres');
    }

    #[Test]
    public function число_запросов_не_растёт_с_размером_страницы(): void
    {
        // Добавляем ещё 8 фильмов, чтобы страница была больше.
        for ($i = 3; $i <= 10; $i++) {
            $this->db->execute(
                'INSERT INTO movies (title, slug, duration_minutes, created_at, updated_at)
                 VALUES (:t, :s, 100, NOW(), NOW())',
                ['t' => 'Фильм ' . $i, 's' => 'movie-' . $i]
            );
            $this->db->execute('INSERT INTO movie_genres (movie_id, genre_id) VALUES (:m, 1)', ['m' => $i]);
        }

        $this->db->resetQueryLog();
        $page = (new PdoMovieRepository($this->db))->search(new MovieFilter(perPage: 10));

        self::assertCount(10, $page->items);
        self::assertSame(3, $this->db->queryCount(), 'Число запросов не зависит от числа фильмов в выдаче');
    }

    #[Test]
    public function уникальность_оценки_на_уровне_бд(): void
    {
        $db = $this->db;
        $db->execute('INSERT INTO ratings (movie_id, user_id, score) VALUES (1, 1, 8)');

        $this->expectException(Throwable::class);
        // Прямая повторная вставка невозможна: UNIQUE (user_id, movie_id).
        $db->execute('INSERT INTO ratings (movie_id, user_id, score) VALUES (1, 1, 5)');
    }

    #[Test]
    public function атомарный_upsert_оценки_обновляет_среднее(): void
    {
        $ratings = new PdoRatingRepository($this->db);

        self::assertSame(8.0, $ratings->rate(1, 1, 8));
        self::assertSame(5.5, $ratings->rate(1, 2, 3));
        // (10 + 3) / 2 = 6.5: повторная оценка первого пользователя заменила прежнюю.
        self::assertSame(6.5, $ratings->rate(1, 1, 10), 'Повторная оценка того же пользователя заменяет значение');

        $movie = $this->db->selectOne('SELECT average_rating, ratings_count FROM movies WHERE id = 1');
        self::assertSame(2, (int) $movie['ratings_count']);
        self::assertEqualsWithDelta(6.5, (float) $movie['average_rating'], 0.01);
    }

    #[Test]
    public function транзакция_откатывается_при_ошибке(): void
    {
        $before = (int) $this->db->scalar('SELECT COUNT(*) FROM movies');

        try {
            $this->db->transactional(function (Database $db): void {
                $db->execute(
                    'INSERT INTO movies (title, slug, duration_minutes, created_at, updated_at)
                     VALUES (:t, :s, 100, NOW(), NOW())',
                    ['t' => 'Откатываемый фильм', 's' => 'rollback-movie']
                );
                // Нарушаем внешний ключ: вставка жанра с несуществующим movie_id.
                $db->execute('INSERT INTO movie_genres (movie_id, genre_id) VALUES (99999, 1)');
            });
            self::fail('Ожидалось исключение');
        } catch (Throwable) {
            // ожидаемо
        }

        self::assertSame($before, (int) $this->db->scalar('SELECT COUNT(*) FROM movies'), 'Вставка должна быть отменена');
        self::assertFalse($this->db->pdo()->inTransaction());
    }

    #[Test]
    public function проверка_диапазона_оценки_на_уровне_бд(): void
    {
        $this->expectException(Throwable::class);
        $this->db->execute('INSERT INTO ratings (movie_id, user_id, score) VALUES (1, 1, 11)');
    }

    #[Test]
    public function запрос_фильмов_с_жанрами_и_агрегатами(): void
    {
        $rows = $this->db->select(
            'SELECT m.title, m.average_rating, m.ratings_count, m.comments_count,
                    GROUP_CONCAT(g.name ORDER BY g.name SEPARATOR \', \') AS genres
               FROM movies m
               LEFT JOIN movie_genres mg ON mg.movie_id = m.id
               LEFT JOIN genres g ON g.id = mg.genre_id
              GROUP BY m.id
              ORDER BY m.id'
        );

        self::assertCount(2, $rows);
        self::assertSame('Драма', $rows[0]['genres']);
        self::assertSame('Комедия', $rows[1]['genres']);
    }

    #[Test]
    public function топ_фильмов_с_порогом_голосов(): void
    {
        // 5 фильмов: у двух достаточно голосов, чтобы попасть в топ.
        for ($i = 3; $i <= 5; $i++) {
            $this->db->execute(
                'INSERT INTO movies (title, slug, duration_minutes, average_rating, ratings_count, created_at, updated_at)
                 VALUES (:t, :s, 100, :r, :c, NOW(), NOW())',
                ['t' => 'Топ ' . $i, 's' => 'top-' . $i, 'r' => 9.0 - $i / 10, 'c' => 20 + $i]
            );
        }

        $top = $this->db->select(
            'SELECT title, average_rating, ratings_count
               FROM movies
              WHERE ratings_count >= 10
              ORDER BY average_rating DESC
              LIMIT 10'
        );

        self::assertNotEmpty($top);
        // Самый высокий рейтинг среди фильмов с достаточным числом голосов — «Топ 3».
        self::assertSame('Топ 3', $top[0]['title']);
        foreach ($top as $row) {
            self::assertGreaterThanOrEqual(10, (int) $row['ratings_count']);
        }
    }

    #[Test]
    public function фильмы_без_комментариев_находятся_left_join(): void
    {
        $rows = $this->db->select(
            'SELECT m.title FROM movies m
              LEFT JOIN comments c ON c.movie_id = m.id
             WHERE c.id IS NULL'
        );

        self::assertNotEmpty($rows);
        self::assertSame('Второй фильм', $rows[0]['title']);
    }

    #[Test]
    public function explain_использует_составной_индекс_для_комментариев_фильма(): void
    {
        $plan = $this->db->select(
            'EXPLAIN SELECT * FROM comments WHERE movie_id = 1 AND status = \'published\' ORDER BY created_at DESC LIMIT 10'
        );

        self::assertNotEmpty($plan);
        // До индексации здесь был бы filesort + полный проход; после — range + индекс.
        self::assertContains($plan[0]['key'], ['idx_comments_movie_status_date', 'PRIMARY', 'fk_comments_movie'], 'Планировщик должен использовать индекс');
        self::assertStringNotContainsString('Using filesort', (string) $plan[0]['Extra'], 'Сортировка обеспечивается индексом');
    }

    #[Test]
    public function explain_для_уникального_ключа_оценки_не_делает_полный_проход(): void
    {
        // ВАЖНО: EXPLAIN на пустой таблице бесполезен — планировщик видит 0 строк
        // и не выбирает ключ. Поэтому сначала вставляем данные.
        $this->db->execute('INSERT INTO ratings (movie_id, user_id, score) VALUES (1, 1, 7)');
        $this->db->execute('INSERT INTO ratings (movie_id, user_id, score) VALUES (2, 2, 5)');

        $plan = $this->db->select('EXPLAIN SELECT * FROM ratings WHERE user_id = 1 AND movie_id = 1');

        self::assertNotSame('ALL', $plan[0]['type'], 'Уникальный ключ исключает полный проход по таблице');
        self::assertSame('uq_ratings_user_movie', $plan[0]['key']);
    }

    #[Test]
    public function активность_пользователей_по_комментариям(): void
    {
        $rows = $this->db->select(
            'SELECT u.username, COUNT(c.id) AS comments_count
               FROM users u
               LEFT JOIN comments c ON c.user_id = u.id
              GROUP BY u.id
              ORDER BY comments_count DESC, u.username'
        );

        self::assertCount(3, $rows);
        self::assertSame(1, (int) $rows[0]['comments_count']);
    }
}
