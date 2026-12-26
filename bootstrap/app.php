<?php

use App\Exceptions\ApiException;
use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\RejectMalformedInput;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: RejectMalformedInput::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Domain rule violations are expected client errors, not incidents.
        $exceptions->dontReport(ApiException::class);

        $exceptions->render(
            fn (Throwable $e, Request $request) => (new ApiExceptionRenderer)($e, $request)
        );
    })->create();
