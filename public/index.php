<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

foreach (['APP_KEY'] as $blankEnv) {
    $fromGetenv = getenv($blankEnv);
    $fromEnv = $_ENV[$blankEnv] ?? null;
    $fromServer = $_SERVER[$blankEnv] ?? null;

    if (($fromGetenv === '' || $fromGetenv === false) && ($fromEnv === '' || $fromEnv === null) && ($fromServer === '' || $fromServer === null)) {
        putenv($blankEnv);
        unset($_ENV[$blankEnv], $_SERVER[$blankEnv]);
    }
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
