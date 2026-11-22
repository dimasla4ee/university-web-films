<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Http;

use RuntimeException;

/**
 * Шаблонизатор на чистом PHP.
 *
 * Единственный способ вывести пользовательские данные — e()/esc(),
 * которое применяет htmlspecialchars с ENT_QUOTES|ENT_SUBSTITUTE.
 * Контекстное правило: HTML-текст и значения атрибутов экранируются одинаково,
 * а JSON для JS передаётся через json_encode с флагами (см. jsonAttr()).
 */
final class View
{
    private const TAG_COUNTERS = [];

    public function __construct(private readonly string $basePath)
    {
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    public static function jsonAttr(mixed $value): string
    {
        return htmlspecialchars(
            (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5,
            'UTF-8'
        );
    }

    /**
     * Рендер шаблона с буферизацией вывода.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $file = $this->basePath . '/' . str_replace(['..', '\\'], '', $template) . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('Шаблон не найден: ' . $template);
        }

        $data['e'] = static fn (mixed $value): string => self::e($value);

        return $this->capture($file, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function capture(string $__file, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }
}
