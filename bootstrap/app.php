<?php

use App\Http\Middleware\AuthAdmin;
use App\Http\Middleware\AuthMakelaran;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureAdminCapability;
use Illuminate\Foundation\Application;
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
        $middleware->alias([
            'auth.makelaran' => AuthMakelaran::class,
            'auth.admin' => AuthAdmin::class,
            'admin.access' => EnsureAdminAccess::class,
            'admin.capability' => EnsureAdminCapability::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
