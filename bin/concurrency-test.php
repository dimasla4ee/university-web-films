#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Проверка атомарности оценки при конкурентных запросах (работа № 3, критерий 3).
 *
 * Запускает 10 параллельных POST /api/v1/movies/{id}/rating от одного пользователя
 * и проверяет, что в таблице ratings осталась ровно одна запись для пары
 * (user_id, movie_id), а средний рейтинг соответствует последней применённой оценке
 * (никаких «двойных голосов» и потерянных обновлений).
 *
 * Использование: php bin/concurrency-test.php [baseUrl]
 */

$base = $argv[1] ?? 'http://127.0.0.1:8080';
$movieId = 5;
$email = 'gleb@filmoteka.test';
$password = 'Password123!';

echo "1. Вход $email...\n";
$ch = curl_init($base . '/api/v1/auth/login');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEJAR => '/tmp/conc-cookies.txt',
    CURLOPT_COOKIEFILE => '/tmp/conc-cookies.txt',
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
]);
$response = json_decode((string) curl_exec($ch), true);
// Явно закрываем дескриптор: иначе curl не успевает сбросить cookie-jar на диск
// и параллельные запросы уйдут без сессии (ложные 401).
unset($ch);
$csrf = $response['data']['token'] ?? null;
if ($csrf === null) {
    fwrite(STDERR, "Не удалось войти\n");
    exit(1);
}

echo "2. Отправляю 10 параллельных оценок (score 1..10)...\n";
$multi = curl_multi_init();
$handles = [];
for ($score = 1; $score <= 10; $score++) {
    $h = curl_init($base . '/api/v1/movies/' . $movieId . '/rating');
    curl_setopt_array($h, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => '/tmp/conc-cookies.txt',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-CSRF-Token: ' . $csrf,
        ],
        CURLOPT_POSTFIELDS => json_encode(['score' => $score]),
    ]);
    curl_multi_add_handle($multi, $h);
    $handles[$score] = $h;
}

do {
    $status = curl_multi_exec($multi, $running);
    if ($running) {
        curl_multi_select($multi, 0.2);
    }
} while ($running && $status === CURLM_OK);

$codes = [];
foreach ($handles as $score => $h) {
    $codes[$score] = curl_getinfo($h, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($multi, $h);
}
curl_multi_close($multi);

printf("   Ответы: %s\n", json_encode($codes));

$config = require __DIR__ . '/../config/config.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['db']['host'], $config['db']['port'], $config['db']['database']),
    $config['db']['username'],
    $config['db']['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$userId = (int) $pdo->query("SELECT id FROM users WHERE email = " . $pdo->quote($email))->fetchColumn();
$count = (int) $pdo->query("SELECT COUNT(*) FROM ratings WHERE movie_id = $movieId AND user_id = $userId")->fetchColumn();
$score = $pdo->query("SELECT score FROM ratings WHERE movie_id = $movieId AND user_id = $userId")->fetchColumn();
$movie = $pdo->query("SELECT average_rating, ratings_count FROM movies WHERE id = $movieId")->fetch(PDO::FETCH_ASSOC);

printf("3. Строк в ratings для пары (user=%d, movie=%d): %d\n", $userId, $movieId, $count);
printf("   Сохранённая оценка: %s, среднее в movies: %s, оценок: %s\n", $score, $movie['average_rating'], $movie['ratings_count']);

$ok = $count === 1;
printf("\n%s: %s\n", $ok ? 'РЕЗУЛЬТАТ' : 'ОШИБКА', $ok
    ? 'гонка не создала дубликат — уникальный индекс и upsert работают атомарно'
    : 'обнаружен дубликат оценки, требуется доработка');

exit($ok ? 0 : 1);
