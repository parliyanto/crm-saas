<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Support\ApiProblem;
use App\Support\ErrorAlert;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], __DIR__.'/../routes/webhook.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Batas panggilan API dihitung per kunci, jadi kuncinya harus dikenali lebih dulu.
        $middleware->prependToPriorityList(ThrottleRequests::class, AuthenticateApiKey::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(fn (Throwable $exception) => ErrorAlert::handle($exception));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(fn (Throwable $exception, Request $request) => $request->is('api/*') ? ApiProblem::from($exception) : null);
    })->create();
