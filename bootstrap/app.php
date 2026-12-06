<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append:[\App\Http\Middleware\SecurityHeaders::class,\App\Http\Middleware\ThrottlePublicAuth::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();

// The one-time cPanel installer writes this private, host-local file.
// It is resolved before Laravel loads configuration, including on Artisan calls.
$publicOverride = __DIR__.'/public-path.php';
if (is_file($publicOverride)) {
    $configured = require $publicOverride;
    if (!is_string($configured) || $configured === '' || !str_starts_with($configured, '/')
        || !is_dir($configured) || realpath($configured) !== $configured) {
        throw new RuntimeException('Directorul public configurat este invalid. Verifică bootstrap/public-path.php.');
    }
    $app->usePublicPath($configured);
}
return $app;
