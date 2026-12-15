<?php

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Laravel\Fortify\Features as Fortify;
use Laravel\Jetstream\Features as Jetstream;

$root = dirname(__DIR__, 2);
require_once $root.'/vendor/autoload.php';

// Only for the four conditional framework tests, in a separate PHPUnit process.
if (PHP_SAPI !== 'cli' || ! defined('PHPUNIT_COMPOSER_INSTALL')
    || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== ':memory:' || getenv('DB_URL') || getenv('APP_CONFIG_CACHE')
    || is_file($root.'/bootstrap/cache/config.php') || is_file($root.'/.env')) {
    throw new RuntimeException('An isolated in-memory PHPUnit process is required.');
}

$app = require $root.'/bootstrap/app.php';
// Load the full configuration including bootstrap/providers.php before taking
// the in-memory snapshot. The application treats alwaysUse as a cached config.
(new LoadConfiguration)->bootstrap($app);
(new RegisterProviders)->bootstrap($app);
$config = $app['config']->all();
if ($config['database']['default'] !== 'sqlite' || $config['database']['connections']['sqlite']['database'] !== ':memory:'
    || ! empty($config['database']['connections']['sqlite']['url']) || $config['app']['env'] !== 'testing') {
    throw new RuntimeException('Unexpected database configuration.');
}
$config['jetstream']['features'][] = Jetstream::api();
$config['fortify']['features'] = array_values(array_diff($config['fortify']['features'], [Fortify::registration()]));
LoadConfiguration::alwaysUse(static fn () => $config);
