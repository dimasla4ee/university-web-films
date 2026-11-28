<?php

declare(strict_types=1);

namespace Filmoteka\Tests\Integration;

use Filmoteka\Application\Exception\RateLimitException;
use Filmoteka\Domain\User\User;
use Filmoteka\Infrastructure\Cache\FileCache;
use Filmoteka\Infrastructure\Security\LoginThrottle;
use Filmoteka\Infrastructure\Security\PasswordPolicy;
use Filmoteka\Infrastructure\Support\Config;
use Filmoteka\Tests\Support\HttpTestClient;
use Filmoteka\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Тесты безопасности (работа № 4, критерий 2: не менее 8 негативных сценариев).
 *
 * Каждая проверка соответствует «карточке угрозы» из отчёта:
 * SQL-инъекция, XSS, CSRF, IDOR, брутфорс, слабый пароль, утечка хеша,
 * недопустимый файл постера.
 */
final class SecurityTest extends TestCase
{
    protected function setUp(): void
    {
        if (!TestDatabase::available()) {
            self::markTestSkipped('Тестовая БД недоступна');
        }
        TestDatabase::reset();
    }

    #[Test]
    public function sql_инъекция_в_поиске_не_ломает_запрос_и_не_раскрывает_данные(): void
    {
        foreach (["' OR 1=1 --", "%' UNION SELECT password_hash FROM users --", "1; DROP TABLE users"] as $payload) {
            $response = HttpTestClient::request('GET', '/api/v1/movies', ['search' => $payload]);
            $json = HttpTestClient::json($response);

            self::assertSame(200, $response->status, 'Запрос с полезной нагрузкой не должен приводить к 500');
            self::assertSame([], $json['data'], 'Инъекция не должна возвращать все строки');
        }

        // Таблица users по-прежнему существует и содержит данные.
        self::assertSame(3, (int) TestDatabase::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    #[Test]
    public function sql_инъекция_в_форме_входа_не_даёт_доступа(): void
    {
        $response = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => "admin@test.local' OR '1'='1",
            'password' => 'любой',
        ]);

        self::assertSame(401, $response->status);
        self::assertArrayNotHasKey('token', HttpTestClient::json($response)['error'] ?? []);
    }

    #[Test]
    public function xss_в_комментарии_экранируется_при_выводе(): void
    {
        $token = $this->login('anna@test.local');
        $payload = '<script>alert("xss")</script><img src=x onerror=alert(1)>';

        $created = HttpTestClient::request('POST', '/api/v1/movies/1/comments', [], ['body' => $payload], ['x-csrf-token' => $token]);
        self::assertSame(201, $created->status);

        // API отдаёт данные как JSON, а не как HTML; теги не исполняются.
        $body = (string) json_encode(HttpTestClient::json($created), JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('<script>', $body, 'Тег script должен быть удалён на входе');

        // В HTML-выдаче опасные символы экранированы.
        $html = $this->webGet('/movies/1');
        self::assertStringNotContainsString('<script>alert', $html);
    }

    #[Test]
    public function csrf_запрос_без_токена_отклоняется(): void
    {
        $this->login('anna@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies/1/comments', [], ['body' => 'Без CSRF']);

        self::assertSame(403, $response->status);
        self::assertSame('forbidden', HttpTestClient::json($response)['error']['code']);
    }

    #[Test]
    public function csrf_чужой_токен_отклоняется(): void
    {
        $this->login('anna@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies/1/comments', [], ['body' => 'Чужой CSRF'], [
            'x-csrf-token' => str_repeat('a', 64),
        ]);

        self::assertSame(403, $response->status);
    }

    #[Test]
    public function idor_чужой_комментарий_удалить_нельзя(): void
    {
        $token = $this->login('anna@test.local');

        // Комментарий 2 принадлежит модератору, anna — обычный пользователь.
        $response = HttpTestClient::request('DELETE', '/api/v1/comments/2', [], [], ['x-csrf-token' => $token]);

        self::assertSame(403, $response->status);
        self::assertSame(1, (int) TestDatabase::pdo()->query('SELECT COUNT(*) FROM comments WHERE id = 2')->fetchColumn());
    }

    #[Test]
    public function неверный_пароль_и_отсутствующий_пользователь_дают_одинаковый_ответ(): void
    {
        $wrong = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => 'anna@test.local', 'password' => 'неверно',
        ]);
        $missing = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => 'нет@test.local', 'password' => 'неверно',
        ]);

        self::assertSame(401, $wrong->status);
        self::assertSame(401, $missing->status);
        self::assertSame(
            HttpTestClient::json($wrong)['error']['message'],
            HttpTestClient::json($missing)['error']['message'],
            'Ответы не должны различаться: иначе возможен перебор учётных записей'
        );
    }

    #[Test]
    public function ограничение_попыток_входа_срабатывает(): void
    {
        $config = new Config(['rate_limit' => ['login' => ['limit' => 3, 'window' => 300]]]);
        $cache = new FileCache(sys_get_temp_dir() . '/filmoteka-test-cache-' . bin2hex(random_bytes(4)));
        $throttle = new LoginThrottle($cache, $config, '10.0.0.1');

        $throttle->hit('anna@test.local');
        $throttle->hit('anna@test.local');
        $throttle->hit('anna@test.local');

        $this->expectException(RateLimitException::class);
        $throttle->assertAllowed('anna@test.local');
    }

    #[Test]
    public function успешный_вход_сбрасывает_счётчик_попыток(): void
    {
        $config = new Config(['rate_limit' => ['login' => ['limit' => 3, 'window' => 300]]]);
        $cache = new FileCache(sys_get_temp_dir() . '/filmoteka-test-cache-' . bin2hex(random_bytes(4)));
        $throttle = new LoginThrottle($cache, $config, '10.0.0.2');

        $throttle->hit('anna@test.local');
        $throttle->clear('anna@test.local');

        $throttle->assertAllowed('anna@test.local');
        self::assertSame(0, $throttle->attempts('anna@test.local'));
    }

    #[Test]
    public function слабый_пароль_отклоняется(): void
    {
        self::assertFalse(PasswordPolicy::validate('123')->isValid());
        self::assertFalse(PasswordPolicy::validate('password')->isValid(), 'Нужна хотя бы одна цифра');
        self::assertFalse(PasswordPolicy::validate('password123')->isValid(), 'Пароль из чёрного списка');
        self::assertTrue(PasswordPolicy::validate('GoodPass9!')->isValid(), 'Корректный пароль должен проходить');
    }

    #[Test]
    public function пароль_хранится_только_в_виде_хеша(): void
    {
        $hash = (string) TestDatabase::pdo()
            ->query("SELECT password_hash FROM users WHERE email = 'anna@test.local'")
            ->fetchColumn();

        self::assertStringStartsWith('$2y$', $hash);
        self::assertStringNotContainsString('Password123!', $hash);
        self::assertTrue(password_verify('Password123!', $hash));
    }

    #[Test]
    public function регистрация_с_существующим_email_даёт_409(): void
    {
        $response = HttpTestClient::request('POST', '/api/v1/auth/register', [], [
            'email' => 'anna@test.local', 'username' => 'anna2', 'password' => 'GoodPass9!',
        ]);

        self::assertSame(409, $response->status);
    }

    #[Test]
    public function api_не_раскрывает_служебные_поля_пользователя(): void
    {
        $this->login('anna@test.local');
        $response = HttpTestClient::request('GET', '/api/v1/me');
        $data = HttpTestClient::json($response)['data'];

        self::assertArrayNotHasKey('password_hash', $data);
        self::assertArrayNotHasKey('is_active', $data);
        self::assertArrayHasKey('username', $data);
    }

    #[Test]
    public function заголовки_безопасности_присутствуют(): void
    {
        $response = HttpTestClient::request('GET', '/api/v1/movies');

        self::assertSame('nosniff', $response->headers['X-Content-Type-Options'] ?? null);
        self::assertSame('DENY', $response->headers['X-Frame-Options'] ?? null);
        self::assertStringContainsString("default-src 'self'", $response->headers['Content-Security-Policy'] ?? '');
        self::assertArrayHasKey('X-Request-Id', $response->headers);
    }

    #[Test]
    public function недопустимый_файл_постера_отклоняется(): void
    {
        $dir = sys_get_temp_dir() . '/filmoteka-upload-' . bin2hex(random_bytes(4));
        mkdir($dir, 0775, true);
        $logger = new \Filmoteka\Infrastructure\Logging\NullLogger();
        $uploader = new \Filmoteka\Infrastructure\Security\PosterUploader($dir, 2 * 1024 * 1024, ['image/jpeg', 'image/png', 'image/webp'], $logger);

        // Подделка: PHP-скрипт с «расширением» картинки.
        $fake = $dir . '/evil.jpg';
        file_put_contents($fake, "<?php echo 'shell'; ?>");

        // is_uploaded_file() отклонит файл, созданный не через HTTP-загрузку.
        $this->expectException(\Filmoteka\Application\Exception\ValidationException::class);
        $uploader->store(['error' => UPLOAD_ERR_OK, 'tmp_name' => $fake, 'size' => filesize($fake), 'name' => 'evil.jpg']);
    }

    #[Test]
    public function exceed_размера_постера_отклоняется(): void
    {
        $dir = sys_get_temp_dir() . '/filmoteka-upload-' . bin2hex(random_bytes(4));
        $uploader = new \Filmoteka\Infrastructure\Security\PosterUploader(
            $dir,
            1024,
            ['image/jpeg'],
            new \Filmoteka\Infrastructure\Logging\NullLogger()
        );

        $this->expectException(\Filmoteka\Application\Exception\ValidationException::class);
        $uploader->store(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'size' => 999999, 'name' => 'big.jpg']);
    }

    #[Test]
    public function журнал_не_содержит_секретов(): void
    {
        $context = \Filmoteka\Infrastructure\Logging\SensitiveDataFilter::clean([
            'password' => 'secret123',
            'token' => 'abc',
            'nested' => ['password_hash' => '$2y$10$...'],
            'safe' => 'value',
        ]);

        self::assertSame('[REDACTED]', $context['password']);
        self::assertSame('[REDACTED]', $context['token']);
        self::assertSame('[REDACTED]', $context['nested']['password_hash']);
        self::assertSame('value', $context['safe']);
    }

    private function login(string $email): string
    {
        $response = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => $email, 'password' => 'Password123!',
        ]);
        self::assertSame(200, $response->status);

        return (string) HttpTestClient::json($response)['data']['token'];
    }

    private function webGet(string $path): string
    {
        $boot = require dirname(__DIR__, 2) . '/src/bootstrap.php';
        $request = \Filmoteka\Infrastructure\Http\Request::create('GET', $path);

        return $boot['application']->handle($request)->body;
    }
}
