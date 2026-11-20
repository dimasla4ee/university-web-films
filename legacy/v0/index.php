<?php
/**
 * ИСХОДНАЯ ВЕРСИЯ киносервиса (до рефакторинга).
 *
 * Файл сохранён как артефакт для работы № 1: он демонстрирует проблемы,
 * которые устраняются в новой архитектуре. НЕ используется приложением
 * и не подключён ни к одному маршруту.
 *
 * Проблемы, видимые в этом файле:
 *  1. Всё в одном файле: конфигурация, SQL, бизнес-логика, HTML.
 *  2. SQL-инъекции: параметр search подставляется напрямую в строку запроса (строка 38).
 *  3. Пароли хранятся в открытом виде (строка 62).
 *  4. XSS: комментарии выводятся без экранирования (строка 95).
 *  5. Нет CSRF-защиты: форма комментария принимает POST без токена.
 *  6. Секреты в коде (строка 12).
 *  7. Нет обработки ошибок: die(mysql_error()) раскрывает структуру БД.
 *  8. N+1: жанры запрашиваются в цикле по каждому фильму (строка 47).
 *  9. Нет разделения прав: удалить комментарий может любой авторизованный.
 * 10. Нет тестов и автозагрузки; изменения в одном месте ломают другие.
 */

// 1) Секреты в коде
$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = 'root123';
$dbName = 'filmoteka';

$conn = mysqli_connect($dbHost, $dbUser, $dbPass, $dbName);
if (!$conn) {
    die('Ошибка подключения: ' . mysqli_connect_error()); // раскрытие деталей
}

session_start();

// 2) SQL-инъекция: значение из запроса попадает прямо в SQL
$search = $_GET['search'] ?? '';
$sql = "SELECT * FROM movies WHERE title LIKE '%$search%'";
$result = mysqli_query($conn, $sql) or die(mysqli_error($conn));

echo '<h1>Каталог</h1>';
echo '<form><input name="search" value="' . $search . '"></form>'; // XSS через атрибут

while ($row = mysqli_fetch_assoc($result)) {
    echo '<div>';
    echo '<a href="movie.php?id=' . $row['id'] . '">' . $row['title'] . '</a>';

    // 8) N+1: отдельный запрос на каждый фильм
    $genres = mysqli_query($conn, "SELECT g.name FROM genres g
        JOIN movie_genres mg ON mg.genre_id = g.id
        WHERE mg.movie_id = " . $row['id']);
    while ($g = mysqli_fetch_assoc($genres)) {
        echo ' [' . $g['name'] . ']';
    }
    echo '</div>';
}

// 3) Пароли в открытом виде; 5) нет CSRF; нет валидации
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];
    $res = mysqli_query($conn, "SELECT * FROM users WHERE email = '$email' AND password = '$password'");
    if (mysqli_num_rows($res) > 0) {
        $_SESSION['user'] = mysqli_fetch_assoc($res);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comment'])) {
    $body = $_POST['body'];
    $movieId = $_POST['movie_id'];
    // 9) Нет проверки владельца, нет проверки роли; 6) нет CSRF
    mysqli_query($conn, "INSERT INTO comments (movie_id, user_id, body)
        VALUES ($movieId, " . (int) $_SESSION['user']['id'] . ", '$body')");
}

// 7) и 4) Вывод комментариев без экранирования
$comments = mysqli_query($conn, "SELECT * FROM comments ORDER BY id DESC");
while ($c = mysqli_fetch_assoc($comments)) {
    echo '<div>' . $c['body'] . '</div>';
}
