<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Security;

use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Domain\User\User;
use Filmoteka\Domain\User\UserRepositoryInterface;
use Filmoteka\Infrastructure\Support\Config;

/**
 * Сессионная аутентификация.
 *
 * Меры защиты:
 *  - cookie с HttpOnly, SameSite=Lax (в HTTPS — Secure), имя не по умолчанию;
 *  - session_regenerate_id(true) после входа и после смены пароля (защита от fixation);
 *  - CSRF-токен на сессию, проверяется для всех изменяющих запросов;
 *  - абсолютное время жизни сессии (SESSION_TTL) и инвалидация при смене роли.
 */
final class SessionManager
{
    private const USER_KEY = 'uid';
    private const CSRF_KEY = 'csrf';
    private const EXPIRES_KEY = 'exp';
    private const LOGIN_AT_KEY = 'login_at';

    private bool $started = false;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly Config $config,
    ) {
    }

    public function start(): void
    {
        if ($this->started || PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;

            return;
        }

        $secure = $this->config->bool('security.cookie_secure', false);
        session_name($this->config->string('security.session_name', 'filmoteka_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => $this->config->string('security.cookie_samesite', 'Lax'),
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_start();
        $this->started = true;
    }

    public function user(): ?User
    {
        $this->start();
        $id = $_SESSION[self::USER_KEY] ?? null;
        if (!is_int($id)) {
            return null;
        }

        $expires = (int) ($_SESSION[self::EXPIRES_KEY] ?? 0);
        if ($expires > 0 && $expires < time()) {
            $this->logout();

            return null;
        }

        return $this->users->findById($id);
    }

    public function login(User $user): void
    {
        // В CLI/тестах сессия может отсутствовать: запускаем её или инициализируем
        // хранилище в памяти, чтобы код был одинаковым в вебе и в тестах.
        $this->start();
        // Новая сессия для аутентифицированного пользователя: старый ID недействителен.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::USER_KEY] = $user->id;
        $_SESSION[self::LOGIN_AT_KEY] = time();
        $_SESSION[self::EXPIRES_KEY] = time() + $this->config->int('security.session_ttl', 1800);
        $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
    }

    public function logout(): void
    {
        $this->start();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => true,
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
            session_destroy();
        }
        $this->started = false;
    }

    /**
     * Регенерация ID без потери данных сессии (смена пароля, повышение прав).
     */
    public function regenerate(): void
    {
        $this->start();
        if (session_status() === PHP_SESSION_ACTIVE && (bool) session_id() !== false && session_id() !== '') {
            session_regenerate_id(true);
        }
        $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        $_SESSION[self::EXPIRES_KEY] = time() + $this->config->int('security.session_ttl', 1800);
    }

    public function csrfToken(): string
    {
        $this->start();
        if (!isset($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION[self::CSRF_KEY];
    }

    public function validateCsrf(?string $token): bool
    {
        $this->start();
        $expected = $_SESSION[self::CSRF_KEY] ?? null;
        if (!is_string($expected) || $expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Простое ограничение частоты на сессии (для форм).
     */
    public function assertRateLimit(string $action, string $bucket): void
    {
        $limit = $this->config->get('rate_limit.' . $action, ['limit' => 5, 'window' => 300]);
        $max = (int) ($limit['limit'] ?? 5);
        $window = (int) ($limit['window'] ?? 300);

        $this->start();
        $key = 'rl_' . $action . '_' . $bucket;
        $data = $_SESSION[$key] ?? ['count' => 0, 'reset' => time() + $window];
        if ($data['reset'] < time()) {
            $data = ['count' => 0, 'reset' => time() + $window];
        }
        $data['count']++;
        $_SESSION[$key] = $data;

        if ($data['count'] > $max) {
            throw new RateLimitException(max(1, $data['reset'] - time()));
        }
    }

    public function sessionId(): string
    {
        return session_id() !== '' ? substr(hash('sha256', session_id()), 0, 12) : '-';
    }
}
