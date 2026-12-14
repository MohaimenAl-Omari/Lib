<?php

use App\Http\Middleware\EnsureLibraryAccountIsActive;
use App\Http\Middleware\LibraryLocale;
use App\Http\Middleware\LibraryRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [LibraryLocale::class, EnsureLibraryAccountIsActive::class]);
        $middleware->alias(['library.role' => LibraryRole::class]);
        if (env('LIBRARY_TRUST_PROXY', false)) {
            $middleware->trustProxies(at: '*');
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()
                && in_array($request->method(), ['POST', 'PUT'], true)
                && in_array($exception->getStatusCode(), [409, 422], true)
                && $exception->getMessage()) {
                return back()->withErrors(['library' => $exception->getMessage()])->withInput();
            }

            return null;
        });
    })->create();
