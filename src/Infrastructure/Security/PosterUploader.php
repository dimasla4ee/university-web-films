<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Security;

use Filmoteka\Application\Exception\ValidationException;
use Filmoteka\Infrastructure\Logging\LoggerInterface;
use Filmoteka\Infrastructure\Persistence\PdoMovieRepository;

/**
 * Загрузка постеров (задание 6 работы № 4).
 *
 * Проверки выполняются последовательно и все на сервере:
 *  1) ошибка загрузки PHP (UPLOAD_ERR_*), в т.ч. превышение upload_max_filesize;
 *  2) размер файла ≤ 2 МБ;
 *  3) MIME по содержимому (finfo), а не по расширению и не по $_FILES['type'];
 *  4) допустимые типы: JPEG/PNG/WebP + проверка getimagesize();
 *  5) расширение назначается сервером по определённому MIME;
 *  6) случайное имя (uuid-подобное), исключающее перезапись и path traversal;
 *  7) файл сохраняется вне web-корня (storage/uploads/posters), отдаётся только
 *     через контроллер, исполнение PHP в каталоге запрещено (.htaccess + nginx).
 */
final class PosterUploader
{
    private const MIME_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly string $uploadDir,
        private readonly int $maxBytes,
        private readonly array $allowedMime,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed>|null $file элемент $_FILES['poster']
     * @return string|null относительный путь для БД (posters/xxxx.jpg)
     */
    public function store(?array $file, ?int $movieId = null): ?string
    {
        if ($file === null || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $error = (int) $file['error'];
        if ($error !== UPLOAD_ERR_OK) {
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл превышает допустимый размер',
                UPLOAD_ERR_PARTIAL => 'Файл загружен не полностью',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Ошибка сохранения файла на сервере',
                default => 'Не удалось загрузить файл',
            };
            throw new ValidationException(['poster' => $message]);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            // is_uploaded_file исключает подмену пути к произвольному файлу сервера.
            throw new ValidationException(['poster' => 'Некорректная загрузка файла']);
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $this->maxBytes) {
            throw new ValidationException(['poster' => sprintf('Размер постера не должен превышать %d КБ', intdiv($this->maxBytes, 1024))]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        if (!in_array($mime, $this->allowedMime, true) || !isset(self::MIME_EXTENSION[$mime])) {
            $this->logger->warning('Отклонена загрузка файла: недопустимый MIME', ['mime' => $mime, 'size' => $size]);
            throw new ValidationException(['poster' => 'Допустимы только изображения JPEG, PNG или WebP']);
        }

        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false || (int) $imageInfo[0] < 50 || (int) $imageInfo[1] < 50) {
            // Содержимое не является изображением нужного размера (полиглот-файлы, «zip в jpg»).
            throw new ValidationException(['poster' => 'Файл не является корректным изображением']);
        }

        if (!is_dir($this->uploadDir . '/posters') && !mkdir($this->uploadDir . '/posters', 0775, true) && !is_dir($this->uploadDir . '/posters')) {
            throw new \RuntimeException('Не удалось создать каталог для постеров');
        }

        $extension = self::MIME_EXTENSION[$mime];
        $name = bin2hex(random_bytes(16)) . '.' . $extension; // 32 hex-символа, без пользовательских данных
        $target = $this->uploadDir . '/posters/' . $name;

        if (!move_uploaded_file($tmpPath, $target)) {
            throw new \RuntimeException('Не удалось сохранить постер');
        }
        @chmod($target, 0644);

        $this->logger->info('Постер сохранён', [
            'file'     => 'posters/' . $name,
            'mime'     => $mime,
            'size'     => $size,
            'movie_id' => $movieId,
        ]);

        return 'posters/' . $name;
    }

    /**
     * Безопасная отдача файла: только из разрешённого каталога,
     * без исполнения, с проверкой реального пути.
     */
    public function stream(string $relativePath): ?array
    {
        $base = realpath($this->uploadDir . '/posters');
        $path = realpath($this->uploadDir . '/' . ltrim($relativePath, '/'));
        if ($base === false || $path === false || !str_starts_with($path, $base) || !is_file($path)) {
            return null;
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return [
            'path' => $path,
            'mime' => isset(self::MIME_EXTENSION[$mime]) ? $mime : 'application/octet-stream',
            'size' => (int) filesize($path),
        ];
    }
}
