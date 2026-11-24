<?php

declare(strict_types=1);

/**
 * Точка сборки приложения для веб-сценария и тестов.
 * Возвращает контейнер, конфигурацию и объект Application.
 */

use Filmoteka\Infrastructure\Http\Application;
use Filmoteka\Infrastructure\Http\Container;
use Filmoteka\Infrastructure\Support\Config;
use Filmoteka\Infrastructure\Support\RequestId;

$root = dirname(__DIR__);

$autoload = $root . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} else {
    // Резервная автозагрузка PSR-4: приложение остаётся работоспособным,
    // даже если composer install ещё не выполнялся.
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'Filmoteka\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $path = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    });
}

require_once $root . '/config/env.php';

$config = Config::fromFile($root . '/config/config.php');
$factories = require $root . '/config/container.php';

RequestId::set(RequestId::generate());

return [
    'root'        => $root,
    'config'      => $config,
    'container'   => new Container($factories($config)),
    'application' => new Application(new Container($factories($config)), $config, $config->bool('app.debug', false)),
];
