<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Controller;

use Filmoteka\Application\Exception\AccessDeniedException;
use Filmoteka\Application\Exception\ValidationException;
use Filmoteka\Application\Service\AuthService;
use Filmoteka\Application\Service\CommentService;
use Filmoteka\Application\Service\MovieService;
use Filmoteka\Domain\Movie\Movie;
use Filmoteka\Domain\Rating\RatingRepositoryInterface;
use Filmoteka\Infrastructure\Http\Request;
use Filmoteka\Infrastructure\Http\Response;
use Filmoteka\Infrastructure\Http\View;
use Filmoteka\Infrastructure\Security\CsrfGuard;
use Filmoteka\Infrastructure\Security\PosterUploader;
use Filmoteka\Infrastructure\Security\SessionManager;
use Filmoteka\Infrastructure\Support\Config;

/**
 * HTML-интерфейс киносервиса. SQL и бизнес-правила отсутствуют:
 * контроллер только разбирает запрос, вызывает сервис и рендерит шаблон.
 */
final class WebController
{
    public function __construct(
        private readonly MovieService $movies,
        private readonly CommentService $comments,
        private readonly AuthService $auth,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf,
        private readonly View $view,
        private readonly Config $config,
        private readonly PosterUploader $uploader,
        private readonly RatingRepositoryInterface $ratings,
    ) {
    }

    /** GET / — каталог с поиском, фильтром и пагинацией. */
    public function catalog(Request $request): Response
    {
        $filter = $this->movies->buildFilter($request->query);
        $page = $this->movies->catalog($filter);
        $user = $this->session->user();

        return Response::html($this->view->render('movies/index', [
            'title'       => 'Каталог фильмов',
            'page'        => $page,
            'filter'      => $filter,
            'genres'      => $this->movies->genres(),
            'user'        => $user,
            'csrf'        => $this->session->csrfToken(),
            'flash'       => $this->flash(),
        ]));
    }

    /** GET /movies/{id} — карточка фильма с комментариями. */
    public function show(Request $request, int $id): Response
    {
        $movie = $this->movies->movie($id);
        $user = $this->session->user();
        $pageNum = max(1, (int) ($request->query['page'] ?? 1));
        $comments = $this->comments->forMovie($id, $pageNum, 10, $user?->isStaff() ?? false);

        return Response::html($this->view->render('movies/show', [
            'title'       => $movie->title,
            'movie'       => $movie,
            'comments'    => $comments,
            'user'        => $user,
            'csrf'        => $this->session->csrfToken(),
            'myRating'    => $user !== null ? $this->ratings->scoreOf($movie->id, $user->id) : null,
            'commentsEnabled' => $this->config->int('pagination.max_per_page', 50) > 0,
            'flash'       => $this->flash(),
        ]));
    }

    /** GET /login */
    public function loginForm(): Response
    {
        return Response::html($this->view->render('auth/login', [
            'title' => 'Вход',
            'user'  => $this->session->user(),
            'csrf'  => $this->session->csrfToken(),
            'error' => $this->flashMessage(),
        ]));
    }

    /** POST /login */
    public function login(Request $request): Response
    {
        $this->csrf->assertValid($this->csrfTokenFrom($request));
        $this->auth->login($request->input());

        return Response::redirect('/');
    }

    /** GET /register */
    public function registerForm(): Response
    {
        return Response::html($this->view->render('auth/register', [
            'title' => 'Регистрация',
            'user'  => $this->session->user(),
            'csrf'  => $this->session->csrfToken(),
            'error' => $this->flashMessage(),
        ]));
    }

    /** POST /register */
    public function register(Request $request): Response
    {
        $this->csrf->assertValid($this->csrfTokenFrom($request));
        $this->auth->register($request->input());

        return Response::redirect('/');
    }

    /** POST /logout */
    public function logout(Request $request): Response
    {
        $this->csrf->assertValid($this->csrfTokenFrom($request));
        $this->auth->logout();

        return Response::redirect('/');
    }

    /** GET /profile */
    public function profile(): Response
    {
        $user = $this->auth->requireUser();

        return Response::html($this->view->render('auth/profile', [
            'title' => 'Профиль',
            'user'  => $user,
            'csrf'  => $this->session->csrfToken(),
            'flash' => $this->flash(),
        ]));
    }

    /** POST /movies/{id}/comments */
    public function storeComment(Request $request, int $movieId): Response
    {
        $this->csrf->assertValid($this->csrfTokenFrom($request));
        $user = $this->auth->requireUser();

        try {
            $this->comments->create($user, $movieId, (string) ($request->input()['body'] ?? ''));
        } catch (ValidationException $e) {
            $this->setFlash('error', implode('; ', $e->errors()));
        }

        return Response::redirect('/movies/' . $movieId . '#comments');
    }

    /** POST /comments/{id}/delete */
    public function deleteComment(Request $request, int $id): Response
    {
        $this->csrf->assertValid($this->csrfTokenFrom($request));
        $user = $this->auth->requireUser();
        $comment = $this->comments->comment($id);

        try {
            $this->comments->delete($user, $id);
            $this->setFlash('success', 'Комментарий удалён');
        } catch (AccessDeniedException $e) {
            $this->setFlash('error', $e->getMessage());
        }

        return Response::redirect('/movies/' . $comment->movieId . '#comments');
    }

    /** POST /movies/{id}/rate — поставить/изменить оценку. */
    public function rate(Request $request, int $movieId): Response
    {
        $this->csrf->assertValid($this->csrfTokenFrom($request));
        $user = $this->auth->requireUser();
        $score = (int) ($request->input()['score'] ?? 0);

        // Атомарный upsert: одна оценка на пользователя и фильм.
        $this->ratings->rate($movieId, $user->id, $score);
        $this->setFlash('success', 'Оценка сохранена');

        return Response::redirect('/movies/' . $movieId);
    }

    /** GET /posters/{name} — отдача постера через контроллер (вне web-корня). */
    public function poster(Request $request, string $name): Response
    {
        $file = $this->uploader->stream('posters/' . basename($name));
        if ($file === null) {
            return Response::text('Not found', 404);
        }

        return Response::binary((string) file_get_contents($file['path']), [
            'Content-Type'           => $file['mime'],
            'Content-Length'         => (string) $file['size'],
            'Cache-Control'          => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function csrfTokenFrom(Request $request): ?string
    {
        $token = $request->header('x-csrf-token') ?? ($request->post['_csrf'] ?? null);

        return is_string($token) ? $token : null;
    }

    private function setFlash(string $type, string $message): void
    {
        $this->session->start();
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /** @return array{type: string, message: string}|null */
    private function flash(): ?array
    {
        $this->session->start();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : null;
    }

    private function flashMessage(): ?string
    {
        return $this->flash()['message'] ?? null;
    }
}
