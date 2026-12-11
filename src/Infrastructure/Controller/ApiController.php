<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Controller;

use Filmoteka\Application\Exception\AccessDeniedException;
use Filmoteka\Application\Exception\BadRequestException;
use Filmoteka\Application\Exception\ConflictException;
use Filmoteka\Application\Exception\UnauthorizedException;
use Filmoteka\Application\Service\AuthService;
use Filmoteka\Application\Service\CommentService;
use Filmoteka\Application\Service\MovieService;
use Filmoteka\Domain\Comment\Comment;
use Filmoteka\Domain\Movie\Movie;
use Filmoteka\Domain\Rating\RatingRepositoryInterface;
use Filmoteka\Domain\Shared\Page;
use Filmoteka\Domain\User\User;
use Filmoteka\Infrastructure\Cache\CacheInterface;
use Filmoteka\Infrastructure\Http\Request;
use Filmoteka\Infrastructure\Http\Response;
use Filmoteka\Infrastructure\Security\CsrfGuard;
use Filmoteka\Infrastructure\Security\RateLimiter;
use Filmoteka\Infrastructure\Security\SessionManager;

/**
 * JSON API v1 (работа № 2).
 *
 * Единый формат ответа:
 *   200/201 → {"data": ...}
 *   ошибка  → {"error": {"code", "message", "details", "request_id"}}
 *
 * Мутирующие методы требуют аутентификации. Доступны два режима:
 *   - cookie-сессия + заголовок X-CSRF-Token (браузер);
 *   - Bearer-токен (внешние клиенты, CSRF не применяется, т.к. нет cookie).
 * Права проверяются на сервере, тело 204 всегда пустое.
 */
final class ApiController
{
    public function __construct(
        private readonly MovieService $movies,
        private readonly CommentService $comments,
        private readonly AuthService $auth,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf,
        private readonly RateLimiter $limiter,
        private readonly CacheInterface $cache,
        private readonly RatingRepositoryInterface $ratings,
    ) {
    }

    // ---------------------------- каталог ----------------------------

    /** GET /api/v1/movies */
    public function index(Request $request): Response
    {
        $this->throttle($request);
        $filter = $this->movies->buildFilter($request->query);
        /** @var Page $page */
        $page = $this->movies->catalog($filter);

        // ETag по содержимому выдачи: условный GET возвращает 304 без тела.
        $payload = array_map(static fn (Movie $m): array => $m->toArray(), $page->items);
        $etag = '"' . substr(hash('sha256', (string) json_encode($payload)), 0, 32) . '"';

        if (str_contains((string) $request->header('if-none-match'), $etag)) {
            return Response::notModified(['ETag' => $etag, 'Cache-Control' => 'private, max-age=60']);
        }

        return Response::json([
            'data' => $payload,
            'meta' => $page->meta() + [
                'sort'      => $filter->sort,
                'direction' => $filter->direction,
                'search'    => $filter->search,
                'genre'     => $filter->genre,
            ],
            'links' => $this->links($filter, $page),
        ], 200, ['ETag' => $etag, 'Cache-Control' => 'private, max-age=60']);
    }

    /** GET /api/v1/movies/{id} */
    public function show(Request $request, int $id): Response
    {
        $this->throttle($request);

        return Response::api($this->movies->movie($id)->toArray());
    }

    /** POST /api/v1/movies — только модератор/администратор */
    public function store(Request $request): Response
    {
        $this->throttle($request);
        $actor = $this->requireStaff($request);
        $movie = $this->movies->create($this->json($request));

        return Response::api($movie->toArray(), 201, [
            'Location' => '/api/v1/movies/' . $movie->id,
        ]);
    }

    /** PATCH /api/v1/movies/{id} — только модератор/администратор */
    public function update(Request $request, int $id): Response
    {
        $this->throttle($request);
        $this->requireStaff($request);
        $movie = $this->movies->update($id, $this->json($request));

        return Response::api($movie->toArray());
    }

    /** DELETE /api/v1/movies/{id} — только администратор */
    public function destroy(Request $request, int $id): Response
    {
        $this->throttle($request);
        $actor = $this->requireUser($request);
        if (!$actor->hasRole(User::ROLE_ADMIN)) {
            throw new AccessDeniedException('Удаление фильмов доступно администратору');
        }

        $this->movies->delete($id);

        return Response::noContent();
    }

    // --------------------------- комментарии -------------------------

    /** GET /api/v1/movies/{movieId}/comments */
    public function comments(Request $request, int $movieId): Response
    {
        $this->throttle($request);
        $page = max(1, (int) filter_var($request->query['page'] ?? 1, FILTER_VALIDATE_INT));
        $perPage = (int) filter_var($request->query['per_page'] ?? 10, FILTER_VALIDATE_INT);
        $perPage = $perPage >= 1 && $perPage <= 50 ? $perPage : 10;
        $user = $this->session->user();

        /** @var Page $pageResult */
        $pageResult = $this->comments->forMovie($movieId, $page, $perPage, $user?->isStaff() ?? false);

        return Response::json([
            'data' => array_map(static fn (Comment $c): array => $c->toArray(), $pageResult->items),
            'meta' => $pageResult->meta(),
        ]);
    }

    /** POST /api/v1/movies/{movieId}/comments */
    public function storeComment(Request $request, int $movieId): Response
    {
        $this->throttle($request);
        $actor = $this->requireUser($request);
        $body = (string) ($this->json($request)['body'] ?? '');
        $comment = $this->comments->create($actor, $movieId, $body);

        return Response::api($comment->toArray(), 201, [
            'Location' => '/api/v1/comments/' . $comment->id,
        ]);
    }

    /** PATCH /api/v1/comments/{id} */
    public function updateComment(Request $request, int $id): Response
    {
        $this->throttle($request);
        $actor = $this->requireUser($request);
        $comment = $this->comments->update($actor, $id, (string) ($this->json($request)['body'] ?? ''));

        return Response::api($comment->toArray());
    }

    /** DELETE /api/v1/comments/{id} */
    public function destroyComment(Request $request, int $id): Response
    {
        $this->throttle($request);
        $actor = $this->requireUser($request);
        $this->comments->delete($actor, $id);

        return Response::noContent();
    }

    // ------------------------- аутентификация ------------------------

    /** POST /api/v1/auth/login */
    public function login(Request $request): Response
    {
        $this->throttle($request);
        $result = $this->auth->login($this->json($request));

        return Response::json([
            'data' => [
                'user'  => $result['user']->toArray(),
                'token' => $result['token'],
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/v1/auth/register */
    public function register(Request $request): Response
    {
        $this->throttle($request);
        $result = $this->auth->register($this->json($request));

        return Response::json(['data' => ['user' => $result['user']->toArray()]], 201, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/v1/auth/logout */
    public function logout(Request $request): Response
    {
        if ($this->session->user() !== null) {
            $this->csrf->assertValid($this->csrfToken($request));
        }
        $this->auth->logout();

        return Response::noContent();
    }

    /** GET /api/v1/me */
    public function me(Request $request): Response
    {
        $user = $this->requireUser($request);

        return Response::api($user->toArray());
    }

    /** POST /api/v1/movies/{id}/rating */
    public function rate(Request $request, int $id): Response
    {
        $this->throttle($request);
        $actor = $this->requireUser($request);
        $score = $this->json($request)['score'] ?? null;
        if (!is_int($score) && !is_numeric($score)) {
            throw new BadRequestException('Поле score обязательно и должно быть целым числом');
        }
        // Ограничение 1–10 проверяется в репозитории/сервисе; повтор молча обновляет оценку.
        $average = $this->ratings->rate($id, $actor->id, (int) $score);

        return Response::api(['movie_id' => $id, 'score' => (int) $score, 'average_rating' => $average]);
    }

    // ---------------------------- помощники ---------------------------

    private function requireUser(Request $request): User
    {
        $user = $this->session->user();
        if ($user === null) {
            throw new UnauthorizedException('Требуется аутентификация');
        }
        // Для cookie-сессии мутирующий запрос обязан содержать CSRF-токен.
        if ($request->bearerToken() === null && !$request->isSafe()) {
            $this->csrf->assertValid($this->csrfToken($request));
        }

        return $user;
    }

    private function requireStaff(Request $request): User
    {
        $user = $this->requireUser($request);
        if (!$user->isStaff()) {
            throw new AccessDeniedException('Изменение каталога доступно модератору или администратору');
        }

        return $user;
    }

    /** @return array<string, mixed> */
    private function json(Request $request): array
    {
        if (!str_contains((string) $request->header('content-type'), 'application/json')) {
            // Принимаем только JSON: иначе легко получить «полуразобранное» тело.
            if ($request->post === [] && $request->rawBody === '') {
                throw new BadRequestException('Ожидается тело запроса в формате JSON');
            }
        }

        try {
            return $request->input();
        } catch (\JsonException) {
            throw new BadRequestException('Тело запроса не является корректным JSON');
        }
    }

    private function csrfToken(Request $request): ?string
    {
        $token = $request->header('x-csrf-token') ?? ($request->post['_csrf'] ?? null);

        return is_string($token) ? $token : null;
    }

    private function throttle(Request $request): void
    {
        $identity = $this->session->user()?->id !== null
            ? 'user:' . $this->session->user()?->id
            : 'ip:' . $request->ip;
        $this->limiter->attempt('api', $identity);
    }

    /** @return array<string, string> */
    private function links(\Filmoteka\Domain\Movie\MovieFilter $filter, Page $page): array
    {
        // Ссылки формируются только из параметров, прошедших валидацию в MovieService:
        // произвольные значения запроса в URL ответа не попадают.
        $query = http_build_query(array_filter([
            'search'    => $filter->search,
            'genre'     => $filter->genre,
            'sort'      => $filter->sort,
            'direction' => $filter->direction,
            'per_page'  => $filter->perPage,
        ], static fn ($v): bool => $v !== null && $v !== ''));
        $base = '/api/v1/movies?' . $query;

        return [
            'self'  => $base . '&page=' . $page->page,
            'first' => $base . '&page=1',
            'prev'  => $page->hasPrev() ? $base . '&page=' . ($page->page - 1) : '',
            'next'  => $page->hasNext() ? $base . '&page=' . ($page->page + 1) : '',
            'last'  => $base . '&page=' . max(1, $page->totalPages()),
        ];
    }

    public function notFound(): Response
    {
        throw new \Filmoteka\Application\Exception\NotFoundException('Маршрут API не найден');
    }

    public function conflict(string $message = 'Конфликт состояния'): never
    {
        throw new ConflictException($message);
    }

    public function cache(): CacheInterface
    {
        return $this->cache;
    }
}
