<?php
/** @var callable $e @var int $status @var string $message @var string $requestId */
$content = (function () use ($e, $status, $message, $requestId): string {
    ob_start(); ?>
    <section class="error-page">
        <h1>Ошибка <?= (int) $status ?></h1>
        <p><?= $e($message) ?></p>
        <p class="muted small">Идентификатор запроса: <code><?= $e($requestId) ?></code> — укажите его при обращении к администратору.</p>
        <p><a href="/">← Вернуться в каталог</a></p>
    </section>
    <?php return (string) ob_get_clean();
})();
require __DIR__ . '/../layouts/main.php';
