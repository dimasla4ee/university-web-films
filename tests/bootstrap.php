<?php

declare(strict_types=1);

/**
 * Bootstrap PHPUnit.
 *
 * Интеграционные тесты используют отдельную тестовую базу (DB_TEST_DATABASE),
 * чтобы прогон не трогал рабочие данные. Если переменные не заданы — берутся
 * значения по умолчанию из config.
 */

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
require_once $root . '/config/env.php';

putenv('APP_ENV=test');
$_ENV['APP_ENV'] = 'test';

// Тестовая БД подставляется в конфиг через переменные окружения.
$testDb = filmoteka_env('DB_TEST_DATABASE', 'filmoteka_test');
putenv('DB_DATABASE=' . $testDb);
$_ENV['DB_DATABASE'] = $testDb;

// Кэш в тестах по умолчанию выключен: тесты не должны зависеть от него.
putenv('CACHE_ENABLED=0');
putenv('CATALOG_CACHE_ENABLED=0');
$_ENV['CACHE_ENABLED'] = '0';

putenv('STORAGE_DIR=' . $root . '/storage');
putenv('UPLOAD_DIR=' . $root . '/storage/uploads');

require_once __DIR__ . '/Support/TestDatabase.php';
require_once __DIR__ . '/Support/HttpTestClient.php';
