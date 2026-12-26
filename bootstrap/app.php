<?php

use App\Http\Middleware\RequireUser;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustLocalNgrokProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(TrustLocalNgrokProxies::class);
        $middleware->validateCsrfTokens(except: [
            'notifications/cron/due-tasks',
            'webhooks/whatsapp',
            'webhooks/telegram',
        ]);
        $middleware->web(append: [
            SecurityHeaders::class,
            RequireUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
