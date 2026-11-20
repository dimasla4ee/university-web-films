<?php
/**
 * ИСХОДНАЯ ВЕРСИЯ: карточка фильма (до рефакторинга). См. комментарии в index.php.
 * Дополнительная проблема: параметр id не приводится к целому, SQL-инъекция.
 */
$conn = mysqli_connect('localhost', 'root', 'root123', 'filmoteka') or die(mysqli_error($conn));
session_start();

$id = $_GET['id'];
$result = mysqli_query($conn, "SELECT * FROM movies WHERE id = $id") or die(mysqli_error($conn));
$movie = mysqli_fetch_assoc($result);

echo '<h1>' . $movie['title'] . '</h1>';
echo '<p>' . $movie['description'] . '</p>';

// Простановка оценки без транзакции и без уникального ограничения:
// повторные нажатия создают дубликаты строк и «раздувают» средний рейтинг.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['score'])) {
    $score = $_POST['score'];
    $userId = (int) $_SESSION['user']['id'];
    mysqli_query($conn, "INSERT INTO ratings (movie_id, user_id, score) VALUES ($id, $userId, $score)");
    $avg = mysqli_query($conn, "SELECT AVG(score) AS a FROM ratings WHERE movie_id = $id");
    $avgRow = mysqli_fetch_assoc($avg);
    mysqli_query($conn, "UPDATE movies SET avg_rating = " . $avgRow['a'] . " WHERE id = $id");
}
