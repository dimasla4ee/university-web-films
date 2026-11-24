<?php

declare(strict_types=1);

namespace Filmoteka\Database;

use Filmoteka\Infrastructure\Persistence\Database;

/**
 * Сидирование базы (работа № 3, задание 3 и работа № 5, задание 5).
 *
 * Два режима:
 *   run(0)      — воспроизводимый демонстрационный набор: 5 жанров, 20 фильмов,
 *                 10 пользователей, 30 комментариев, 20 оценок;
 *   run(N)      — дополнительно N случайных записей для замеров производительности
 *                 (генерируются с фиксированным seed, поэтому результат повторяем).
 */
final class Seeder
{
    /** @var array<string, array{0: string, 1: string}> название => [slug, описание] */
    private const GENRES = [
        'Драма'      => ['drama', 'Серьёзные истории о людях и выборах'],
        'Комедия'    => ['comedy', 'Лёгкие фильмы с юмором'],
        'Фантастика' => ['sci-fi', 'Будущее, технологии, космос'],
        'Триллер'    => ['thriller', 'Напряжение и неожиданные повороты'],
        'Анимация'   => ['animation', 'Мультипликационные фильмы'],
    ];

    /** @var array<int, array{0: string, 1: int, 2: int, 3: array<int, string>}> */
    private const MOVIES = [
        ['Побег из Шоушенка', 1994, 142, ['Драма']],
        ['Крёстный отец', 1972, 175, ['Драма', 'Триллер']],
        ['Тёмный рыцарь', 2008, 152, ['Триллер']],
        ['Криминальное чтиво', 1994, 154, ['Триллер', 'Драма']],
        ['Список Шиндлера', 1993, 195, ['Драма']],
        ['Форрест Гамп', 1994, 142, ['Драма', 'Комедия']],
        ['Начало', 2010, 148, ['Фантастика', 'Триллер']],
        ['Матрица', 1999, 136, ['Фантастика']],
        ['Интерстеллар', 2014, 169, ['Фантастика', 'Драма']],
        ['Бойцовский клуб', 1999, 139, ['Драма', 'Триллер']],
        ['Иван Васильевич меняет профессию', 1973, 88, ['Комедия', 'Фантастика']],
        ['Служебный роман', 1977, 159, ['Комедия', 'Драма']],
        ['Москва слезам не верит', 1980, 148, ['Драма', 'Комедия']],
        ['Сталкер', 1979, 163, ['Фантастика', 'Драма']],
        ['Унесённые призраками', 2001, 125, ['Анимация', 'Фантастика']],
        ['Мой сосед Тоторо', 1988, 86, ['Анимация']],
        ['ВАЛЛ·И', 2008, 98, ['Анимация', 'Фантастика']],
        ['История игрушек', 1995, 81, ['Анимация', 'Комедия']],
        ['Дюна', 2021, 155, ['Фантастика', 'Драма']],
        ['Оппенгеймер', 2023, 180, ['Драма']],
    ];

    /** @var array<int, array{0: string, 1: string, 2: string}> email, username, role */
    private const USERS = [
        ['admin@filmoteka.test', 'admin', 'admin'],
        ['moderator@filmoteka.test', 'moderator', 'moderator'],
        ['anna@filmoteka.test', 'anna', 'user'],
        ['boris@filmoteka.test', 'boris', 'user'],
        ['vera@filmoteka.test', 'vera', 'user'],
        ['gleb@filmoteka.test', 'gleb', 'user'],
        ['dina@filmoteka.test', 'dina', 'user'],
        ['egor@filmoteka.test', 'egor', 'user'],
        ['zhanna@filmoteka.test', 'zhanna', 'user'],
        ['ivan@filmoteka.test', 'ivan', 'user'],
    ];

    private const COMMENT_TEXTS = [
        'Отличный фильм, пересматриваю каждый год.',
        'Сюжет держит в напряжении до финала.',
        'Музыка и операторская работа выше всяких похвал.',
        'Не понял восторгов вокруг этой картины.',
        'Актёрская игра на высоте, особенно во второй половине.',
        'Смотрел с детьми, всем понравилось.',
        'Финал оставил много вопросов — в хорошем смысле.',
        'Слишком затянуто, на мой взгляд.',
        'Классика, которую стоит смотреть в оригинальной озвучке.',
        'Спецэффекты для своего времени выглядят достойно.',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly string $seedDir,
    ) {
    }

    public function run(int $bulk = 0): void
    {
        if ((int) $this->db->scalar('SELECT COUNT(*) FROM genres') === 0) {
            $this->seedBase();
        } else {
            echo "  = базовые данные уже есть, пропуск (используйте db:reset)\n";
        }

        if ($bulk > 0) {
            $this->seedBulk($bulk);
        }

        $this->report();
    }

    private function seedBase(): void
    {
        echo "  + жанры (5)\n";
        $genreIds = [];
        foreach (self::GENRES as $name => [$slug, $description]) {
            $this->db->execute(
                'INSERT INTO genres (name, slug) VALUES (:n, :s)',
                ['n' => $name, 's' => $slug]
            );
            $genreIds[$name] = (int) $this->db->scalar('SELECT id FROM genres WHERE slug = :s', ['s' => $slug]);
        }

        echo "  + пользователи (10), пароль Password123!\n";
        $hash = password_hash('Password123!', PASSWORD_DEFAULT);
        $userIds = [];
        foreach (self::USERS as [$email, $username, $role]) {
            $this->db->execute(
                'INSERT INTO users (email, username, password_hash, role, display_name, created_at, updated_at)
                 VALUES (:e, :u, :h, :r, :d, NOW(), NOW())',
                [
                    'e' => $email,
                    'u' => $username,
                    'h' => $hash,
                    'r' => $role,
                    'd' => ucfirst($username),
                ]
            );
            $userIds[$username] = (int) $this->db->scalar('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        }

        echo "  + фильмы (20)\n";
        $movieIds = [];
        foreach (self::MOVIES as [$title, $year, $duration, $genres]) {
            $slug = $this->slugify($title);
            $this->db->execute(
                'INSERT INTO movies (title, slug, description, year, duration_minutes, created_at, updated_at)
                 VALUES (:t, :s, :d, :y, :dur, NOW(), NOW())',
                [
                    't'   => $title,
                    's'   => $slug,
                    'd'   => sprintf('Учебное описание фильма «%s» (%d). Жанры: %s.', $title, $year, implode(', ', $genres)),
                    'y'   => $year,
                    'dur' => $duration,
                ]
            );
            $movieId = (int) $this->db->scalar('SELECT id FROM movies WHERE slug = :s', ['s' => $slug]);
            $movieIds[] = $movieId;
            foreach ($genres as $genre) {
                $this->db->execute(
                    'INSERT INTO movie_genres (movie_id, genre_id) VALUES (:m, :g)',
                    ['m' => $movieId, 'g' => $genreIds[$genre]]
                );
            }
        }

        $plainUsers = array_values(array_filter(array_keys($userIds), static fn (string $u): bool => !in_array($u, ['admin'], true)));

        echo "  + оценки (20)\n";
        mt_srand(20241211);
        $rated = 0;
        for ($i = 0; $i < 20; $i++) {
            $movieId = $movieIds[$i % count($movieIds)];
            $userId = $userIds[$plainUsers[$i % count($plainUsers)]];
            $score = (int) (1 + ($i * 7) % 10); // 1..10, распределено детерминированно
            $this->db->execute(
                'INSERT INTO ratings (movie_id, user_id, score, created_at, updated_at)
                 VALUES (:m, :u, :s, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE score = VALUES(score)',
                ['m' => $movieId, 'u' => $userId, 's' => $score]
            );
            $rated++;
        }

        echo "  + комментарии (30)\n";
        $commentCount = 0;
        for ($i = 0; $i < 30; $i++) {
            $movieId = $movieIds[$i % count($movieIds)];
            $userId = $userIds[$plainUsers[($i * 3) % count($plainUsers)]];
            $this->db->execute(
                'INSERT INTO comments (movie_id, user_id, body, status, created_at, updated_at)
                 VALUES (:m, :u, :b, :st, DATE_SUB(NOW(), INTERVAL :age MINUTE), NOW())',
                [
                    'm'   => $movieId,
                    'u'   => $userId,
                    'b'   => self::COMMENT_TEXTS[$i % count(self::COMMENT_TEXTS)] . ' #' . ($i + 1),
                    'st'  => 'published',
                    'age' => $i * 37,
                ]
            );
            $commentCount++;
        }

        // Пересчёт денормализованных агрегатов после вставки.
        $this->db->execute('UPDATE movies m SET
            m.average_rating = (SELECT ROUND(AVG(r.score), 2) FROM ratings r WHERE r.movie_id = m.id),
            m.ratings_count  = (SELECT COUNT(*) FROM ratings r WHERE r.movie_id = m.id),
            m.comments_count = (SELECT COUNT(*) FROM comments c WHERE c.movie_id = m.id AND c.status = \'published\')');

        echo "  + история просмотров (15)\n";
        for ($i = 0; $i < 15; $i++) {
            $this->db->execute(
                'INSERT INTO watch_history (user_id, movie_id, position_seconds, watched_at)
                 VALUES (:u, :m, :p, DATE_SUB(NOW(), INTERVAL :d DAY))',
                [
                    'u' => $userIds[$plainUsers[$i % count($plainUsers)]],
                    'm' => $movieIds[($i * 5) % count($movieIds)],
                    'p' => ($i * 137) % 5400,
                    'd' => $i % 20,
                ]
            );
        }
    }

    /**
     * Массовая генерация для замеров производительности (N записей).
     * Данные распределены так, чтобы индексы реально «работали».
     */
    private function seedBulk(int $rows): void
    {
        $existing = (int) $this->db->scalar('SELECT COUNT(*) FROM movies');
        if ($existing > 30) {
            echo "  = массовые данные уже есть ({$existing} фильмов), пропуск\n";

            return;
        }

        $target = max($rows, 10_000);
        echo "  + массовая генерация: {$target} фильмов, столько же комментариев и оценок\n";
        mt_srand(42);

        $genreIds = array_map('intval', array_column($this->db->select('SELECT id FROM genres'), 'id'));
        $userIds = array_map('intval', array_column($this->db->select('SELECT id FROM users'), 'id'));
        $adjectives = ['Тайный', 'Последний', 'Первый', 'Красный', 'Холодный', 'Тихий', 'Летний', 'Железный', 'Ночной', 'Седьмой'];
        $nouns = ['город', 'рейс', 'берег', 'свидетель', 'маршрут', 'садовник', 'поезд', 'маяк', 'портрет', 'эксперимент'];

        $this->db->beginTransaction();
        try {
            $batch = [];
            for ($i = 0; $i < $target; $i++) {
                $title = $adjectives[mt_rand(0, 9)] . ' ' . $nouns[mt_rand(0, 9)] . ' ' . ($i + 1);
                $batch[] = [$title, 'bulk-' . $i, 1950 + mt_rand(0, 70), mt_rand(70, 200)];
            }

            foreach (array_chunk($batch, 500) as $chunk) {
                $values = [];
                $params = [];
                foreach ($chunk as $index => [$title, $slug, $year, $duration]) {
                    $values[] = '(:t' . $index . ', :s' . $index . ', :y' . $index . ', :d' . $index . ', NOW(), NOW())';
                    $params['t' . $index] = $title;
                    $params['s' . $index] = $slug;
                    $params['y' . $index] = $year;
                    $params['d' . $index] = $duration;
                }
                $this->db->execute(
                    'INSERT INTO movies (title, slug, year, duration_minutes, created_at, updated_at) VALUES '
                    . implode(', ', $values),
                    $params
                );
            }

            $ids = array_map('intval', array_column($this->db->select('SELECT id FROM movies WHERE slug LIKE :p', ['p' => 'bulk-%']), 'id'));

            // Комментарии и оценки для массовых фильмов (по одной записи на фильм).
            foreach (array_chunk($ids, 400) as $chunk) {
                $values = [];
                $params = [];
                $valuesR = [];
                $paramsR = [];
                foreach ($chunk as $index => $movieId) {
                    $values[] = '(:m' . $index . ', :u' . $index . ', :b' . $index . ', \'published\', NOW(), NOW())';
                    $params['m' . $index] = $movieId;
                    $params['u' . $index] = $userIds[mt_rand(0, count($userIds) - 1)];
                    $params['b' . $index] = 'Массовый отзыв для замера производительности ' . $movieId;

                    $valuesR[] = '(:rm' . $index . ', :ru' . $index . ', :rs' . $index . ', NOW(), NOW())';
                    $paramsR['rm' . $index] = $movieId;
                    $paramsR['ru' . $index] = $userIds[mt_rand(0, count($userIds) - 1)];
                    $paramsR['rs' . $index] = mt_rand(1, 10);
                }

                $this->db->execute(
                    'INSERT INTO comments (movie_id, user_id, body, status, created_at, updated_at) VALUES '
                    . implode(', ', $values),
                    $params
                );

                $this->db->execute(
                    'INSERT IGNORE INTO ratings (movie_id, user_id, score, created_at, updated_at) VALUES '
                    . implode(', ', $valuesR),
                    $paramsR
                );
            }

            // Привязка жанров к массовым фильмам (1–2 жанра на фильм):
            // без этого фильтр по жанру в каталоге работал бы на нерепрезентативных данных.
            foreach (array_chunk($ids, 500) as $chunk) {
                $values = [];
                $params = [];
                foreach ($chunk as $index => $movieId) {
                    $primary = $genreIds[mt_rand(0, count($genreIds) - 1)];
                    $values[] = '(:mp' . $index . ', :gp' . $index . ')';
                    $params['mp' . $index] = $movieId;
                    $params['gp' . $index] = $primary;
                    if (mt_rand(0, 1) === 0) {
                        $secondary = $genreIds[mt_rand(0, count($genreIds) - 1)];
                        if ($secondary !== $primary) {
                            $values[] = '(:ms' . $index . ', :gs' . $index . ')';
                            $params['ms' . $index] = $movieId;
                            $params['gs' . $index] = $secondary;
                        }
                    }
                }
                $this->db->execute(
                    'INSERT IGNORE INTO movie_genres (movie_id, genre_id) VALUES ' . implode(', ', $values),
                    $params
                );
            }

            $this->db->execute('UPDATE movies m SET
                m.average_rating = (SELECT ROUND(AVG(r.score), 2) FROM ratings r WHERE r.movie_id = m.id),
                m.ratings_count  = (SELECT COUNT(*) FROM ratings r WHERE r.movie_id = m.id),
                m.comments_count = (SELECT COUNT(*) FROM comments c WHERE c.movie_id = m.id AND c.status = \'published\')');

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function report(): void
    {
        echo "Готово. Строк в таблицах:\n";
        foreach (['users', 'genres', 'movies', 'movie_genres', 'comments', 'ratings', 'watch_history'] as $table) {
            printf("  %-15s %6d\n", $table, (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $table));
        }
    }

    private function slugify(string $value): string
    {
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '',
            'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
            ' ' => '-', '·' => '-', '—' => '-',
        ];
        $slug = strtr(mb_strtolower($value), $map);
        $slug = preg_replace('/[^a-z0-9\-]+/u', '-', $slug) ?? '';
        $slug = trim(preg_replace('/-+/', '-', $slug) ?? '', '-');

        return $slug !== '' ? $slug : 'movie';
    }
}
