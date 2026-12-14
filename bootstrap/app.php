<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: [
            'vetmu/webhooks/xendit',
        ]);
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'vetmu.enabled' => \App\Http\Middleware\VetMuEnabledMiddleware::class,
            'vetmu.clinic' => \App\Http\Middleware\VetMuClinicMiddleware::class,
            'vetmu.owner' => \App\Http\Middleware\VetMuOwnerMiddleware::class,
            'vetmu.active_sub' => \App\Http\Middleware\VetMuActiveSubscriptionMiddleware::class,
            'vetmu.feature' => \App\Http\Middleware\VetMuFeatureMiddleware::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
