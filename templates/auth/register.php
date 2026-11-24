<?php
/** @var callable $e @var string $csrf @var string|null $error */
$content = (function () use ($e, $csrf, $error): string {
    ob_start(); ?>
    <section class="form-card">
        <h1>Регистрация</h1>
        <?php if ($error !== null): ?><div class="flash flash-error"><?= $e($error) ?></div><?php endif; ?>
        <form method="post" action="/register">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>E-mail <input type="email" name="email" required maxlength="190" autocomplete="email"></label>
            <label>Логин <input type="text" name="username" required minlength="3" maxlength="50" pattern="[A-Za-z0-9_\-]+" autocomplete="username"></label>
            <label>Пароль <input type="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password"></label>
            <p class="muted small">Пароль: не короче 8 символов и хотя бы одна цифра. Проверка на клиенте — удобство, окончательно данные проверяются на сервере.</p>
            <button type="submit">Создать аккаунт</button>
        </form>
    </section>
    <?php return (string) ob_get_clean();
})();
require __DIR__ . '/../layouts/main.php';
