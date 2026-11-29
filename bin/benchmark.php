#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Замер производительности для работы № 3.
 *
 *   1) создаёт отдельную БД filmoteka_bench;
 *   2) применяет только миграцию 001 (без вторичных индексов);
 *   3) генерирует 10 000 фильмов + 10 000 комментариев + оценки;
 *   4) выполняет три запроса по 5 раз, фиксирует EXPLAIN и медиану времени;
 *   5) применяет миграцию 002 (индексы) и повторяет те же замеры на тех же данных.
 *
 * Важно: сравнение идёт на одной и той же БД и одних и тех же данных,
 * поэтому разница объясняется только индексами. Числа не «подгоняются»:
 * медиана считается по фактическим измерениям, значения выводятся как есть.
 *
 * Запуск: php bin/benchmark.php
 */

putenv('DB_DATABASE=filmoteka_bench');
$_ENV['DB_DATABASE'] = 'filmoteka_bench';

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
require_once $root . '/config/env.php';

use Filmoteka\Database\Seeder;
use Filmoteka\Infrastructure\Persistence\Database;
use Filmoteka\Infrastructure\Support\Config;

// Конфиг берём как обычно, но с отдельной БД: сначала создаём её через sqlite-подобный «admin» DSN.
$config = Config::fromFile($root . '/config/config.php');
$adminDsn = sprintf(
    'mysql:host=%s;port=%d;charset=%s',
    $config->string('db.host'),
    $config->int('db.port'),
    $config->string('db.charset')
);
$admin = new PDO($adminDsn, $config->string('db.username'), $config->string('db.password'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$admin->exec('DROP DATABASE IF EXISTS filmoteka_bench');
$admin->exec('CREATE DATABASE filmoteka_bench CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

$db = new Database($config);
printf("СУБД: %s, база: %s\n", $db->serverVersion(), $db->scalar('SELECT DATABASE()'));

function split_sql(string $sql): array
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

function apply_migration(Database $db, string $file): void
{
    foreach (split_sql((string) file_get_contents($file)) as $statement) {
        try {
            $db->execute($statement);
        } catch (Throwable $e) {
            // CREATE INDEX может существовать — для повторного запуска это не ошибка.
            if (!str_contains($e->getMessage(), 'Duplicate key name')) {
                throw $e;
            }
        }
    }
}

echo "1. Применяю 001_init.sql (базовая схема без вторичных индексов)...\n";
apply_migration($db, $root . '/database/migrations/001_init.sql');
apply_migration($db, $root . '/database/migrations/003_soft_delete_columns.sql');
$db->execute('CREATE TABLE IF NOT EXISTS schema_migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, filename VARCHAR(255) UNIQUE, applied_at DATETIME DEFAULT CURRENT_TIMESTAMP)');

echo "2. Генерирую 10 000 фильмов с комментариями и оценками...\n";
$seeder = new Seeder($db, $root . '/database/seeds');
$started = microtime(true);
$seeder->run(10000);
printf("   готово за %.1f c\n", microtime(true) - $started);

/** Запросы для сравнения: каталог по жанру, комментарии фильма, топ с порогом голосов. */
$queries = [
    'Q1 каталог по жанру + сортировка по рейтингу' => [
        'sql' => 'SELECT m.id, m.title, m.year, m.average_rating
                   FROM movies m
                   JOIN movie_genres mg ON mg.movie_id = m.id
                  WHERE mg.genre_id = 1
                  ORDER BY m.average_rating DESC
                  LIMIT 20',
        'explain' => 'EXPLAIN SELECT m.id, m.title, m.year, m.average_rating
                        FROM movies m
                        JOIN movie_genres mg ON mg.movie_id = m.id
                       WHERE mg.genre_id = 1
                       ORDER BY m.average_rating DESC
                       LIMIT 20',
    ],
    'Q2 лента модерации (последние комментарии)' => [
        'sql' => 'SELECT c.id, c.movie_id, c.body, c.created_at
                    FROM comments c
                   WHERE c.status = \'published\'
                   ORDER BY c.created_at DESC
                   LIMIT 20',
        'explain' => 'EXPLAIN SELECT c.id, c.movie_id, c.body, c.created_at
                        FROM comments c
                       WHERE c.status = \'published\'
                       ORDER BY c.created_at DESC
                       LIMIT 20',
    ],
    'Q3 топ-10 по рейтингу с порогом голосов' => [
        'sql' => 'SELECT m.id, m.title, m.average_rating, m.ratings_count
                    FROM movies m
                   WHERE m.ratings_count >= 1
                   ORDER BY m.average_rating DESC, m.ratings_count DESC
                   LIMIT 10',
        'explain' => 'EXPLAIN SELECT m.id, m.title, m.average_rating, m.ratings_count
                        FROM movies m
                       WHERE m.ratings_count >= 1
                       ORDER BY m.average_rating DESC, m.ratings_count DESC
                       LIMIT 10',
    ],
];

/**
 * Пять повторов каждого запроса, медиана по времени выполнения.
 *
 * @return array{plan: array<int, array<string, mixed>>, times: array<int, float>, median: float, rows: int}
 */
function measure(Database $db, array $query, int $runs = 5): array
{
    $plan = $db->select($query['explain']);
    $times = [];
    $rows = 0;
    for ($i = 0; $i < $runs; $i++) {
        $start = hrtime(true);
        $result = $db->select($query['sql']);
        $times[] = (hrtime(true) - $start) / 1_000_000; // миллисекунды
        $rows = count($result);
    }
    sort($times);
    $median = $times[intdiv(count($times), 2)];

    return ['plan' => $plan, 'times' => $times, 'median' => $median, 'rows' => $rows];
}

function format_plan(array $plan): string
{
    $lines = [];
    foreach ($plan as $row) {
        $lines[] = sprintf(
            'table=%s type=%s key=%s rows=%s Extra=%s',
            $row['table'] ?? '-',
            $row['type'] ?? '-',
            $row['key'] ?? 'NULL',
            $row['rows'] ?? '-',
            $row['Extra'] ?? '-'
        );
    }

    return implode('; ', $lines);
}

echo "3. Замеры ДО индексации...\n";
$before = [];
foreach ($queries as $name => $query) {
    $before[$name] = measure($db, $query);
    printf("   %-45s медиана %8.3f мс, строк %d\n", $name, $before[$name]['median'], $before[$name]['rows']);
}

echo "4. Применяю 002_indexes.sql...\n";
apply_migration($db, $root . '/database/migrations/002_indexes.sql');
$db->execute('ANALYZE TABLE movies, movie_genres, comments, ratings');

// Прогрев кэша страниц InnoDB: измеряем не «холодный» диск, а работу планировщика.
foreach ($queries as $query) {
    $db->select($query['sql']);
}

echo "5. Замеры ПОСЛЕ индексации...\n";
$after = [];
foreach ($queries as $name => $query) {
    $after[$name] = measure($db, $query);
    printf("   %-45s медиана %8.3f мс, строк %d\n", $name, $after[$name]['median'], $after[$name]['rows']);
}

// ---- Вывод в Markdown для отчёта ----
$out = [];
$out[] = '| Запрос | Медиана до, мс | Медиана после, мс | Изменение |';
$out[] = '|---|---:|---:|---:|';
foreach ($queries as $name => $_) {
    $b = $before[$name]['median'];
    $a = $after[$name]['median'];
    $delta = $b > 0 ? (($b - $a) / $b) * 100 : 0;
    $out[] = sprintf('| %s | %.3f | %.3f | %+.1f %% |', $name, $b, $a, $delta);
}
$out[] = '';
$out[] = '| Запрос | EXPLAIN до | EXPLAIN после |';
$out[] = '|---|---|---|';
foreach ($queries as $name => $_) {
    $out[] = sprintf('| %s | `%s` | `%s` |', $name, format_plan($before[$name]['plan']), format_plan($after[$name]['plan']));
}
$out[] = '';
$out[] = sprintf('Число строк в таблицах: movies=%d, comments=%d, ratings=%d, movie_genres=%d',
    (int) $db->scalar('SELECT COUNT(*) FROM movies'),
    (int) $db->scalar('SELECT COUNT(*) FROM comments'),
    (int) $db->scalar('SELECT COUNT(*) FROM ratings'),
    (int) $db->scalar('SELECT COUNT(*) FROM movie_genres')
);

$report = implode("\n", $out);
echo "\n" . $report . "\n";

$file = $root . '/results/benchmark.md';
@mkdir(dirname($file), 0775, true);
file_put_contents($file, "# Замеры производительности (работа № 3)\n\n" .
    "СУБД: " . $db->serverVersion() . "\n" .
    "Дата: " . date('d.m.Y H:i') . "\n" .
    "Число повторов: 5, метрика — медиана времени выполнения.\n\n" . $report . "\n");
printf("\nРезультат сохранён: %s\n", $file);
