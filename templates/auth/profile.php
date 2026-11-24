<?php
/** @var callable $e @var \Filmoteka\Domain\User\User $user @var string $csrf */
$content = (function () use ($e, $user, $csrf): string {
    ob_start(); ?>
    <section class="form-card">
        <h1>Профиль</h1>
        <dl class="profile">
            <dt>Логин</dt><dd><?= $e($user->username) ?></dd>
            <dt>E-mail</dt><dd><?= $e($user->email) ?></dd>
            <dt>Отображаемое имя</dt><dd><?= $e($user->name()) ?></dd>
            <dt>Роль</dt><dd><?= $e($user->role) ?></dd>
            <dt>Дата регистрации</dt><dd><?= $e((string) $user->createdAt) ?></dd>
            <dt>Смена пароля</dt><dd>после смены пароля идентификатор сессии перегенерируется</dd>
        </dl>
        <p class="muted small">Хеш пароля не выводится ни в интерфейсе, ни в API.</p>
    </section>
    <?php return (string) ob_get_clean();
})();
require __DIR__ . '/../layouts/main.php';
