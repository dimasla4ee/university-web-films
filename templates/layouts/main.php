<?php
/**
 * Общий каркас страницы.
 * Все данные выводятся через $e() (htmlspecialchars ENT_QUOTES). CSP в заголовках
 * запрещает inline-скрипты, поэтому JS подключается отдельным файлом из public/.
 * @var callable $e
 * @var string $title
 * @var string $content
 * @var \Filmoteka\Domain\User\User|null $user
 */
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> — Фильмотека</title>
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/">Фильмотека</a>
    <nav class="nav">
        <a href="/">Каталог</a>
        <?php if ($user !== null): ?>
            <a href="/profile"><?= $e($user->name()) ?></a>
            <form method="post" action="/logout" class="inline">
                <input type="hidden" name="_csrf" value="<?= $e($csrf ?? '') ?>">
                <button type="submit" class="link">Выйти</button>
            </form>
        <?php else: ?>
            <a href="/login">Вход</a>
            <a href="/register">Регистрация</a>
        <?php endif; ?>
        <a href="/api/v1/movies" class="muted">API</a>
    </nav>
</header>
<main class="container">
    <?php if (!empty($flash) && is_array($flash)): ?>
        <div class="flash flash-<?= $e($flash['type'] ?? 'info') ?>"><?= $e($flash['message'] ?? '') ?></div>
    <?php endif; ?>
    <?= $content ?>
</main>
<footer class="footer">
    <span>Учебный киносервис · PHP <?= $e(PHP_VERSION) ?></span>
    <span>Работы № 1–5 по дисциплине «Разработка веб-приложений»</span>
</footer>
<script src="/assets/app.js" defer></script>
</body>
</html>
