<?php

declare(strict_types=1);

/**
 * Роутер для встроенного сервера PHP: статические файлы из public/ отдаются как есть,
 * всё остальное уходит во front controller.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = __DIR__ . $path;

if (is_string($path) && $path !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    return false;
}

require __DIR__ . '/index.php';
