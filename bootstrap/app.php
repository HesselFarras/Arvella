<?php

use App\Http\Middleware\SecurityHeaders;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Illuminate\Foundation\Application;
use Illuminate\Support\Env;

Env::extend(function () {
    return new class implements \Dotenv\Repository\Adapter\AdapterInterface
    {
        public function read(string $name)
        {
            return \PhpOption\None::create();
        }

        public function write(string $name, string $value): bool
        {
            return false;
        }

        public function delete(string $name): bool
        {
            if ($name === 'APP_KEY' && ((getenv($name) === '') || (($_ENV[$name] ?? null) === '') || (($_SERVER[$name] ?? null) === ''))) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            }

            return true;
        }

        public static function create()
        {
            return \PhpOption\Some::create(new self);
        }

        public function isSupported(): bool
        {
            return true;
        }
    };
}, 'blank-app-key');
Env::getRepository()->delete('APP_KEY');
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->validateCsrfTokens(except: ['api/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
