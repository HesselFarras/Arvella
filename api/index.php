<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// 1. Buat struktur folder wajib di /tmp
$storageFolders = [
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/framework/cache',
    '/tmp/storage/logs',
    '/tmp/bootstrap/cache',
];

foreach ($storageFolders as $folder) {
    if (! is_dir($folder)) {
        mkdir($folder, 0755, true);
    }
}

// 2. Set Environment Path
putenv('APP_STORAGE_PATH=/tmp/storage');
putenv('VIEW_COMPILED_PATH=/tmp/storage/framework/views');
putenv('LOG_CHANNEL=stderr');

if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || str_ends_with($_SERVER['HTTP_HOST'] ?? '', '.vercel.app')) {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['REQUEST_SCHEME'] = 'https';
    $_SERVER['SERVER_PORT'] = '443';
}

// 3. Autoload & App Bootstrapping
require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';

// Force path storage & compiled views di level container
$app->useStoragePath('/tmp/storage');
$app->useBootstrapPath('/tmp/bootstrap');
// Config View Path Explicitly
$app->afterResolving('view', function ($view) {
    $view->getFinder()->addLocation(base_path('resources/views'));
});

// 4. Run Kernel
$kernel = $app->make(Kernel::class);
$app->make('config')->set([
    'view.compiled' => '/tmp/storage/framework/views',
    'session.files' => '/tmp/storage/framework/sessions',
    'cache.stores.file.path' => '/tmp/storage/framework/cache',
]);

$requestUri = $_GET['route'] ?? parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$pathInfo = $_SERVER['PATH_INFO'] ?? $_SERVER['ORIG_PATH_INFO'] ?? $_SERVER['REDIRECT_URL'] ?? '';

if ($pathInfo !== '' && $pathInfo !== '/api/index.php' && $pathInfo !== '/api/index.php/') {
    $requestUri = str_starts_with($pathInfo, '/api/') ? $pathInfo : '/api'.$pathInfo;
}

if (str_starts_with($requestUri, '/api/index.php')) {
    $requestUri = substr($requestUri, strlen('/api/index.php')) ?: '/';
    $requestUri = '/api'.($requestUri === '/' ? '' : $requestUri);
}

$_SERVER['REQUEST_URI'] = $requestUri.(isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?'.$_SERVER['QUERY_STRING'] : '');

$response = $kernel->handle(
    $request = Request::capture()
);

$response->send();

$kernel->terminate($request, $response);
