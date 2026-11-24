<?php

declare(strict_types=1);

/**
 * Единственная публичная точка входа (web-корень = public/).
 * Служебные каталоги (src, config, storage, tests, .env) лежат выше и по HTTP недоступны.
 */

use Filmoteka\Infrastructure\Http\Request;

$boot = require dirname(__DIR__) . '/src/bootstrap.php';

/** @var Filmoteka\Infrastructure\Http\Application $application */
$application = $boot['application'];
$request = Request::fromGlobals();
$response = $application->handle($request);
$application->send($response);
