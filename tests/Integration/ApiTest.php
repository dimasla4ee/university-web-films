<?php

declare(strict_types=1);

namespace Filmoteka\Tests\Integration;

use Filmoteka\Tests\Support\HttpTestClient;
use Filmoteka\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Интеграционные тесты JSON API (работа № 2, критерий 3: минимум 8 автоматических проверок).
 *
 * Проверяются статусы, формат ошибок, права ролей, CSRF, пагинация,
 * отсутствие тела у 204 и отсутствие хешей/токенов в ответах.
 */
final class ApiTest extends TestCase
{
    private static ?string $csrf = null;

    protected function setUp(): void
    {
        if (!TestDatabase::available()) {
            self::markTestSkipped('Тестовая БД недоступна (нужен MySQL/MariaDB и DB_TEST_DATABASE)');
        }
        TestDatabase::reset();
    }

    #[Test]
    public function каталог_доступен_без_авторизации(): void
    {
        $response = HttpTestClient::request('GET', '/api/v1/movies');
        $json = HttpTestClient::json($response);

        self::assertSame(200, $response->status);
        self::assertCount(2, $json['data']);
        self::assertSame(2, $json['meta']['total']);
        self::assertArrayHasKey('ETag', $response->headers);
    }

    #[Test]
    public function карточка_несуществующего_фильма_404_в_едином_формате(): void
    {
        $response = HttpTestClient::request('GET', '/api/v1/movies/9999');
        $json = HttpTestClient::json($response);

        self::assertSame(404, $response->status);
        self::assertSame('not_found', $json['error']['code']);
        self::assertArrayHasKey('request_id', $json['error']);
        self::assertArrayHasKey('message', $json['error']);
        // Трассировка и SQL в ответе отсутствуют.
        self::assertArrayNotHasKey('trace', $json['error']);
    }

    #[Test]
    public function per_page_больше_50_даёт_422(): void
    {
        $response = HttpTestClient::request('GET', '/api/v1/movies', ['per_page' => 51]);

        self::assertSame(422, $response->status);
        self::assertSame('validation_failed', HttpTestClient::json($response)['error']['code']);
    }

    #[Test]
    public function недопустимое_поле_сортировки_отклоняется(): void
    {
        $response = HttpTestClient::request('GET', '/api/v1/movies', ['sort' => 'password_hash']);

        self::assertSame(422, $response->status);
    }

    #[Test]
    public function поиск_и_фильтр_по_жанру(): void
    {
        $search = HttpTestClient::json(HttpTestClient::request('GET', '/api/v1/movies', ['search' => 'Тестовый']));
        self::assertSame(1, $search['meta']['total']);

        $genre = HttpTestClient::json(HttpTestClient::request('GET', '/api/v1/movies', ['genre' => 'comedy']));
        self::assertSame(1, $genre['meta']['total']);
        self::assertSame('Второй фильм', $genre['data'][0]['title']);
    }

    #[Test]
    public function создание_фильма_без_авторизации_401(): void
    {
        $response = HttpTestClient::request('POST', '/api/v1/movies', [], [
            'title' => 'Без авторизации', 'duration_minutes' => 100,
        ]);

        self::assertSame(401, $response->status);
        self::assertSame('unauthorized', HttpTestClient::json($response)['error']['code']);
    }

    #[Test]
    public function создание_фильма_обычным_пользователем_403(): void
    {
        $token = $this->login('anna@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies', [], [
            'title' => 'Попытка пользователя', 'duration_minutes' => 100,
        ], ['x-csrf-token' => $token]);

        self::assertSame(403, $response->status);
        self::assertSame('forbidden', HttpTestClient::json($response)['error']['code']);
    }

    #[Test]
    public function создание_фильма_модератором_с_csrf_201(): void
    {
        $token = $this->login('moder@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies', [], [
            'title' => 'Новый фильм API',
            'description' => 'Создан интеграционным тестом',
            'year' => 2021,
            'duration_minutes' => 120,
            'genre_ids' => [1],
        ], ['x-csrf-token' => $token]);

        self::assertSame(201, $response->status);
        self::assertArrayHasKey('Location', $response->headers);
        self::assertSame('Новый фильм API', HttpTestClient::json($response)['data']['title']);
    }

    #[Test]
    public function создание_фильма_без_csrf_403(): void
    {
        $this->login('moder@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies', [], [
            'title' => 'Без CSRF', 'duration_minutes' => 100,
        ]);

        self::assertSame(403, $response->status);
        self::assertSame('forbidden', HttpTestClient::json($response)['error']['code']);
    }

    #[Test]
    public function невалидные_данные_создания_дают_422(): void
    {
        $token = $this->login('moder@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies', [], [
            'title' => '',
            'year' => 1700,
            'duration_minutes' => 0,
            'genre_ids' => [42],
        ], ['x-csrf-token' => $token]);

        self::assertSame(422, $response->status);
        $errors = HttpTestClient::json($response)['error']['details']['errors'];
        self::assertArrayHasKey('title', $errors);
        self::assertArrayHasKey('year', $errors);
        self::assertArrayHasKey('duration_minutes', $errors);
        self::assertArrayHasKey('genre_ids', $errors);
    }

    #[Test]
    public function создание_комментария_и_удаление_своего(): void
    {
        $token = $this->login('anna@test.local');

        $created = HttpTestClient::request('POST', '/api/v1/movies/1/comments', [], [
            'body' => 'Комментарий из API-теста',
        ], ['x-csrf-token' => $token]);

        self::assertSame(201, $created->status);
        $commentId = HttpTestClient::json($created)['data']['id'];
        // Хеш пароля и служебные поля не утекают.
        self::assertArrayNotHasKey('password_hash', HttpTestClient::json($created)['data']);

        $deleted = HttpTestClient::request('DELETE', '/api/v1/comments/' . $commentId, [], [], ['x-csrf-token' => $token]);
        self::assertSame(204, $deleted->status);
        self::assertSame('', $deleted->body, 'Ответ 204 не должен содержать тело');
    }

    #[Test]
    public function чужой_комментарий_изменить_нельзя_403(): void
    {
        $token = $this->login('anna@test.local');
        // Комментарий 2 принадлежит модератору.
        $response = HttpTestClient::request('PATCH', '/api/v1/comments/2', [], [
            'body' => 'Попытка изменить чужой комментарий',
        ], ['x-csrf-token' => $token]);

        self::assertSame(403, $response->status);
    }

    #[Test]
    public function модератор_может_скрыть_чужой_комментарий(): void
    {
        $token = $this->login('moder@test.local');

        $response = HttpTestClient::request('PATCH', '/api/v1/comments/1', [], [
            'body' => 'Отредактировано модератором',
        ], ['x-csrf-token' => $token]);

        self::assertSame(200, $response->status);
        self::assertSame('Отредактировано модератором', HttpTestClient::json($response)['data']['body']);
    }

    #[Test]
    public function etag_условный_запрос_возвращает_304(): void
    {
        $first = HttpTestClient::request('GET', '/api/v1/movies');
        $etag = $first->headers['ETag'];

        $second = HttpTestClient::request('GET', '/api/v1/movies', [], [], ['if-none-match' => $etag]);

        self::assertSame(304, $second->status);
        self::assertSame('', $second->body);
    }

    #[Test]
    public function оценка_вне_диапазона_422(): void
    {
        $token = $this->login('anna@test.local');

        $response = HttpTestClient::request('POST', '/api/v1/movies/1/rating', [], ['score' => 42], ['x-csrf-token' => $token]);

        self::assertSame(422, $response->status);
    }

    #[Test]
    public function повторная_оценка_обновляет_а_не_дублирует(): void
    {
        $token = $this->login('anna@test.local');
        HttpTestClient::request('POST', '/api/v1/movies/1/rating', [], ['score' => 7], ['x-csrf-token' => $token]);
        $second = HttpTestClient::request('POST', '/api/v1/movies/1/rating', [], ['score' => 9], ['x-csrf-token' => $token]);

        self::assertSame(200, $second->status);
        self::assertSame(9, HttpTestClient::json($second)['data']['score']);
        $count = (int) TestDatabase::pdo()
            ->query('SELECT COUNT(*) FROM ratings WHERE movie_id = 1 AND user_id = 1')
            ->fetchColumn();
        self::assertSame(1, $count, 'На пару пользователь+фильм должна быть одна оценка');
    }

    #[Test]
    public function вход_с_неверным_паролем_401_и_без_раскрытия_деталей(): void
    {
        $response = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => 'anna@test.local',
            'password' => 'неверный-пароль',
        ]);

        self::assertSame(401, $response->status);
        $json = HttpTestClient::json($response);
        self::assertSame('unauthorized', $json['error']['code']);
        self::assertStringNotContainsString('anna', json_encode($json, JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function ответ_входа_не_содержит_хеша_пароля(): void
    {
        $response = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => 'anna@test.local',
            'password' => 'Password123!',
        ]);

        self::assertSame(200, $response->status);
        $body = json_encode(HttpTestClient::json($response), JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('password_hash', (string) $body);
        self::assertStringNotContainsString('$2y$', (string) $body);
    }

    #[Test]
    public function метод_не_поддерживается_405(): void
    {
        $response = HttpTestClient::request('DELETE', '/api/v1/movies');
        self::assertSame(405, $response->status);
    }

    /**
     * Вход через API и получение CSRF-токена сессии.
     */
    private function login(string $email): string
    {
        $response = HttpTestClient::request('POST', '/api/v1/auth/login', [], [
            'email' => $email,
            'password' => 'Password123!',
        ]);
        self::assertSame(200, $response->status, 'Не удалось войти как ' . $email);

        return (string) HttpTestClient::json($response)['data']['token'];
    }
}
