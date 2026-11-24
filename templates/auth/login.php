<?php
/** @var callable $e @var string $csrf @var string|null $error */
$content = (function () use ($e, $csrf, $error): string {
    ob_start(); ?>
    <section class="form-card">
        <h1>Вход</h1>
        <?php if ($error !== null): ?><div class="flash flash-error"><?= $e($error) ?></div><?php endif; ?>
        <form method="post" action="/login">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>E-mail
                <input type="email" name="email" required autocomplete="username" maxlength="190">
            </label>
            <label>Пароль
                <input type="password" name="password" required autocomplete="current-password" maxlength="128">
            </label>
            <button type="submit">Войти</button>
        </form>
        <p class="muted small">Учебные учётные записи: anna@filmoteka.test, moderator@filmoteka.test, admin@filmoteka.test; пароль Password123!</p>
    </section>
    <?php return (string) ob_get_clean();
})();
require __DIR__ . '/../layouts/main.php';
