<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

use Filmoteka\Domain\Movie\Genre;
use Filmoteka\Domain\Movie\Movie;
use Filmoteka\Domain\Movie\MovieDraft;
use Filmoteka\Domain\Movie\MovieFilter;
use Filmoteka\Domain\Movie\MovieRepositoryInterface;
use Filmoteka\Domain\Shared\Page;
use Filmoteka\Infrastructure\Cache\CacheInterface;
use Filmoteka\Infrastructure\Logging\LoggerInterface;

/**
 * Декоратор кэша каталога на 60 секунд (доп. задание работы № 1).
 *
 * Почему декоратор, а не код внутри сервиса: MovieService ничего не знает о кэше,
 * PDO-репозиторий остаётся «чистым», а включение/отключение кэша — одна строка
 * в контейнере. Любая изменяющая операция сбрасывает весь префикс catalog:*,
 * поэтому данные в выдаче не устаревают после добавления фильма или комментария.
 */
final class CachedMovieRepository implements MovieRepositoryInterface
{
    public function __construct(
        private readonly MovieRepositoryInterface $inner,
        private readonly CacheInterface $cache,
        private readonly int $ttl = 60,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function search(MovieFilter $filter): Page
    {
        $key = $this->key($filter);

        /** @var Page|null $cached */
        $cached = $this->cache->get($key);
        if ($cached instanceof Page) {
            $this->logger?->info('Кэш каталога: попадание', ['key' => $key]);

            return $cached;
        }

        $page = $this->inner->search($filter);
        $this->cache->set($key, $page, $this->ttl);
        $this->logger?->info('Кэш каталога: промах', ['key' => $key, 'ttl' => $this->ttl]);

        return $page;
    }

    public function findById(int $id): ?Movie
    {
        return $this->inner->findById($id);
    }

    public function findBySlug(string $slug): ?Movie
    {
        return $this->inner->findBySlug($slug);
    }

    public function create(MovieDraft $draft): Movie
    {
        $movie = $this->inner->create($draft);
        $this->invalidate();

        return $movie;
    }

    public function update(int $id, MovieDraft $draft): Movie
    {
        $movie = $this->inner->update($id, $draft);
        $this->invalidate();

        return $movie;
    }

    public function delete(int $id): bool
    {
        $deleted = $this->inner->delete($id);
        $this->invalidate();

        return $deleted;
    }

    public function exists(int $id): bool
    {
        return $this->inner->exists($id);
    }

    public function refreshAggregates(int $movieId): void
    {
        $this->inner->refreshAggregates($movieId);
        // Изменилось число комментариев — каталог показывает этот агрегат.
        $this->invalidate();
    }

    public function genres(): array
    {
        return $this->inner->genres();
    }

    public function genresOf(int $movieId): array
    {
        return $this->inner->genresOf($movieId);
    }

    public function invalidate(): void
    {
        $this->cache->invalidatePrefix('catalog:search');
        $this->logger?->info('Кэш каталога инвалидирован');
    }

    private function key(MovieFilter $filter): string
    {
        return 'catalog:search:' . md5(implode('|', [
            (string) $filter->search,
            (string) $filter->genre,
            $filter->page,
            $filter->perPage,
            $filter->sort,
            $filter->direction,
        ]));
    }
}
