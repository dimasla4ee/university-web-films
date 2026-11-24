<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Logging;

use Filmoteka\Infrastructure\Support\RequestId;

/**
 * Журнал в файл построчно (JSON-строки).
 *
 * Каждая запись содержит идентификатор запроса — по нему можно связать
 * сообщение об ошибке, показанное пользователю, с серверным журналом.
 * Секреты, пароли и Cookie в журнал не пишутся (см. SensitiveDataFilter).
 */
final class FileLogger implements LoggerInterface
{
    public function __construct(
        private readonly string $file,
        private readonly string $minLevel = 'info',
    ) {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function write(string $level, string $message, array $context = []): void
    {
        $line = json_encode([
            'ts'         => date(DATE_ATOM),
            'level'      => $level,
            'request_id' => RequestId::current(),
            'message'    => $message,
            'context'    => SensitiveDataFilter::clean($context),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        @file_put_contents($this->file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
