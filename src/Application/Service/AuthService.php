<?php

declare(strict_types=1);

namespace Filmoteka\Application\Service;

use Filmoteka\Application\Exception\AccessDeniedException;
use Filmoteka\Application\Exception\ConflictException;
use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Application\Exception\UnauthorizedException;
use Filmoteka\Domain\User\User;
use Filmoteka\Domain\User\UserRepositoryInterface;
use Filmoteka\Infrastructure\Security\LoginThrottle;
use Filmoteka\Infrastructure\Security\SessionManager;
use Filmoteka\Infrastructure\Support\Config;

/**
 * Аутентификация и регистрация.
 *
 * Пароли хранятся только как password_hash(PASSWORD_DEFAULT) и сверяются
 * password_verify(); после успешного входа идентификатор сессии перегенерируется.
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly SessionManager $session,
        private readonly LoginThrottle $throttle,
        private readonly Config $config,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{user: User, token: string}
     */
    public function register(array $input): array
    {
        $this->session->assertRateLimit('register', 'register');

        $validator = new Validator($input);
        $validator
            ->required('email', 'E-mail')
            ->email('email', 'E-mail')
            ->required('username', 'Логин')
            ->stringLength('username', 'Логин', 3, 50)
            ->pattern('username', 'Логин', '/^[A-Za-z0-9_\-]+$/u', 'может содержать только латиницу, цифры, «_» и «-»')
            ->required('password', 'Пароль')
            ->stringLength('password', 'Пароль', $this->config->int('security.password_min', 8), 128)
            ->pattern('password', 'Пароль', '/\d/', 'должен содержать хотя бы одну цифру');
        $validator->failIfInvalid();

        $email = mb_strtolower(trim((string) $input['email']));
        $username = trim((string) $input['username']);

        if ($this->users->emailExists($email)) {
            throw new ConflictException('Пользователь с таким e-mail уже зарегистрирован');
        }
        if ($this->users->usernameExists($username)) {
            throw new ConflictException('Такой логин уже занят');
        }

        $hash = password_hash((string) $input['password'], PASSWORD_DEFAULT);
        $user = $this->users->create($email, $username, $hash);
        $this->session->login($user);

        return ['user' => $user, 'token' => $this->session->csrfToken()];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{user: User, token: string}
     */
    public function login(array $input): array
    {
        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $key = $email !== '' ? $email : 'anonymous';

        // Ограничение частоты попыток входа: ключ — e-mail + IP.
        $this->throttle->assertAllowed($key);

        if ($email === '' || $password === '') {
            $this->throttle->hit($key);

            throw new UnauthorizedException('Неверный e-mail или пароль');
        }

        $credentials = $this->users->findCredentialsByEmail($email);
        // Фиктивная проверка при отсутствии пользователя: время ответа не выдаёт
        // существование учётной записи.
        $hash = $credentials['password_hash'] ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $verified = password_verify($password, $hash);

        if ($credentials === null || !$verified || !(bool) $credentials['is_active']) {
            $this->throttle->hit($key);

            throw new UnauthorizedException('Неверный e-mail или пароль');
        }

        $user = $this->users->findById((int) $credentials['id']);
        if ($user === null) {
            throw new UnauthorizedException('Неверный e-mail или пароль');
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user->id, password_hash($password, PASSWORD_DEFAULT));
        }

        $this->throttle->clear($key);
        $this->session->login($user);

        return ['user' => $user, 'token' => $this->session->csrfToken()];
    }

    public function logout(): void
    {
        $this->session->logout();
    }

    public function currentUser(): ?User
    {
        return $this->session->user();
    }

    public function requireUser(): User
    {
        $user = $this->session->user();
        if ($user === null) {
            throw new UnauthorizedException();
        }

        return $user;
    }

    public function requireStaff(): User
    {
        $user = $this->requireUser();
        if (!$user->isStaff()) {
            throw new AccessDeniedException('Операция доступна модератору или администратору');
        }

        return $user;
    }

    /** @param array<string, mixed> $input */
    public function changePassword(User $user, array $input): void
    {
        $credentials = $this->users->findCredentialsByEmail($user->email);
        if ($credentials === null || !password_verify((string) ($input['current_password'] ?? ''), (string) $credentials['password_hash'])) {
            throw new UnauthorizedException('Текущий пароль указан неверно');
        }

        $validator = new Validator($input);
        $validator
            ->required('new_password', 'Новый пароль')
            ->stringLength('new_password', 'Новый пароль', $this->config->int('security.password_min', 8), 128)
            ->custom('new_password', ($input['new_password'] ?? null) !== ($input['current_password'] ?? null), 'Новый пароль должен отличаться от текущего');
        $validator->failIfInvalid();

        $this->users->updatePasswordHash($user->id, password_hash((string) $input['new_password'], PASSWORD_DEFAULT));
        $this->session->regenerate();
    }

    public function throwRateLimit(int $retryAfter): never
    {
        throw new RateLimitException($retryAfter);
    }
}
