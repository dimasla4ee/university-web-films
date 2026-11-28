<?php

declare(strict_types=1);

namespace Filmoteka\Tests\Support;

use Filmoteka\Infrastructure\Persistence\Database;
use Filmoteka\Infrastructure\Support\Config;
use PDO;

/**
 * Подготовка тестовой БД: миграции + минимальный набор данных.
 * Таблицы пересоздаются один раз за прогон (static-флаг), данные —
 * перед каждым тестовым классом через reset().
 */
final class TestDatabase
{
    private static bool $schemaReady = false;

    public static function config(): Config
    {
        return Config::fromFile(dirname(__DIR__, 2) . '/config/config.php');
    }

    public static function database(): Database
    {
        return new Database(self::config());
    }

    public static function available(): bool
    {
        try {
            self::database()->pdo();
            self::ensureSchema();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }

        $db = self::database();
        $db->execute('SET FOREIGN_KEY_CHECKS = 0');
        $tables = array_column($db->select('SHOW TABLES'), 'Tables_in_' . (string) $db->scalar('SELECT DATABASE()'));
        foreach ($tables as $table) {
            $db->execute('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $table) . '`');
        }
        $db->execute('SET FOREIGN_KEY_CHECKS = 1');

        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [] as $file) {
            $sql = (string) file_get_contents($file);
            foreach (self::split($sql) as $statement) {
                $db->execute($statement);
            }
        }

        self::$schemaReady = true;
    }

    /**
     * Чистые таблицы + детерминированный набор: 2 пользователя, 2 фильма, 3 жанра.
     */
    public static function reset(): void
    {
        self::ensureSchema();
        $db = self::database();
        $db->execute('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['comments', 'ratings', 'watch_history', 'movie_genres', 'movies', 'genres', 'users', 'audit_log', 'idempotency_keys'] as $table) {
            $db->execute('DELETE FROM ' . $table);
            // Сброс AUTO_INCREMENT: тесты ссылаются на фиксированные ID (1, 2),
            // поэтому набор данных должен быть полностью воспроизводимым.
            $db->execute('ALTER TABLE ' . $table . ' AUTO_INCREMENT = 1');
        }
        $db->execute('SET FOREIGN_KEY_CHECKS = 1');

        $hash = password_hash('Password123!', PASSWORD_DEFAULT);

        foreach ([
            ['anna@test.local', 'anna', 'user'],
            ['moder@test.local', 'moder', 'moderator'],
            ['admin@test.local', 'admin', 'admin'],
        ] as [$email, $username, $role]) {
            $db->execute(
                'INSERT INTO users (email, username, password_hash, role, display_name, created_at, updated_at)
                 VALUES (:e, :u, :h, :r, :d, NOW(), NOW())',
                ['e' => $email, 'u' => $username, 'h' => $hash, 'r' => $role, 'd' => ucfirst($username)]
            );
        }

        foreach ([['Драма', 'drama'], ['Комедия', 'comedy'], ['Фантастика', 'sci-fi']] as [$name, $slug]) {
            $db->execute('INSERT INTO genres (name, slug) VALUES (:n, :s)', ['n' => $name, 's' => $slug]);
        }

        foreach ([
            ['Тестовый фильм', 'test-movie', 2000, 100, 8.5, 10],
            ['Второй фильм', 'second-movie', 2010, 90, 6.0, 5],
        ] as [$title, $slug, $year, $duration, $rating, $ratings]) {
            $db->execute(
                'INSERT INTO movies (title, slug, description, year, duration_minutes, average_rating, ratings_count, created_at, updated_at)
                 VALUES (:t, :s, :d, :y, :dur, :r, :rc, NOW(), NOW())',
                [
                    't' => $title, 's' => $slug, 'd' => 'Описание ' . $title, 'y' => $year,
                    'dur' => $duration, 'r' => $rating, 'rc' => $ratings,
                ]
            );
        }

        $db->execute('INSERT INTO movie_genres (movie_id, genre_id) SELECT 1, id FROM genres WHERE slug = :s', ['s' => 'drama']);
        $db->execute('INSERT INTO movie_genres (movie_id, genre_id) SELECT 2, id FROM genres WHERE slug = :s', ['s' => 'comedy']);

        $db->execute(
            'INSERT INTO comments (movie_id, user_id, body, status, created_at, updated_at)
             VALUES (1, 1, :b, \'published\', NOW(), NOW())',
            ['b' => 'Первый комментарий теста']
        );
        $db->execute(
            'INSERT INTO comments (movie_id, user_id, body, status, created_at, updated_at)
             VALUES (1, 2, :b, \'published\', NOW(), NOW())',
            ['b' => 'Второй комментарий (чужой)']
        );
    }

    /** @return array<int, string> */
    private static function split(string $sql): array
    {
        $lines = [];
        foreach (explode("\n", $sql) as $line) {
            if (trim($line) === '' || str_starts_with(trim($line), '--')) {
                continue;
            }
            $lines[] = $line;
        }

        return array_values(array_filter(array_map('trim', explode(';', implode("\n", $lines)))));
    }

    public static function pdo(): PDO
    {
        return self::database()->pdo();
    }
}
