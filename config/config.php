<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

filmoteka_load_env(dirname(__DIR__) . '/.env');

$root = dirname(__DIR__);

return [
    'app' => [
        'name'    => 'Фильмотека',
        'env'     => filmoteka_env('APP_ENV', 'local'),
        'debug'   => filmoteka_env_bool('APP_DEBUG', true),
        'url'     => filmoteka_env('APP_URL', 'http://localhost:8080'),
        'locale'  => 'ru_RU',
        'version' => '1.0.0',
    ],
    'paths' => [
        'root'     => $root,
        'views'    => $root . '/templates',
        'storage'  => filmoteka_env('STORAGE_DIR', $root . '/storage'),
        'logs'     => filmoteka_env('STORAGE_DIR', $root . '/storage') . '/logs',
        'cache'    => filmoteka_env('STORAGE_DIR', $root . '/storage') . '/cache',
        'uploads'  => filmoteka_env('UPLOAD_DIR', $root . '/storage/uploads'),
        'migrations' => $root . '/database/migrations',
        'seeds'    => $root . '/database/seeds',
    ],
    'db' => [
        'driver'   => 'mysql',
        'host'     => filmoteka_env('DB_HOST', '127.0.0.1'),
        'port'     => filmoteka_env_int('DB_PORT', 3306),
        'database' => filmoteka_env('DB_DATABASE', 'filmoteka'),
        'username' => filmoteka_env('DB_USERNAME', 'filmoteka'),
        'password' => filmoteka_env('DB_PASSWORD', ''),
        'charset'  => 'utf8mb4',
    ],
    'security' => [
        // Ключ для подписи идентификаторов запросов и CSRF; обязателен в production.
        'app_key'            => filmoteka_env('APP_KEY', ''),
        'session_name'       => 'filmoteka_session',
        'session_ttl'        => filmoteka_env_int('SESSION_TTL', 1800),
        'cookie_secure'      => filmoteka_env_bool('COOKIE_SECURE', false),
        'cookie_samesite'    => filmoteka_env('COOKIE_SAMESITE', 'Lax'),
        'password_min'       => 8,
        'poster_max_bytes'   => 2 * 1024 * 1024,
        'poster_mime'        => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_sort'       => ['title', 'year', 'rating', 'created_at', 'comments_count'],
        'trusted_proxies'    => [],
    ],
    'rate_limit' => [
        'login'    => ['limit' => 5, 'window' => 300],
        'register' => ['limit' => 3, 'window' => 900],
        'comment'  => ['limit' => 10, 'window' => 300],
        'api'      => ['limit' => 120, 'window' => 60],
    ],
    'cache' => [
        'catalog_ttl' => filmoteka_env_int('CATALOG_CACHE_TTL', 60),
        'directory'   => filmoteka_env('STORAGE_DIR', $root . '/storage') . '/cache',
    ],
    'pagination' => [
        'default_per_page' => 10,
        'max_per_page'     => 50,
    ],
];
