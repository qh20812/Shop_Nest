<?php

use App\Http\Middleware\EnsureEmailIsVerifiedIfProvided;
use App\Http\Middleware\EnsureWalletAccess;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IsAdmin;
use App\Http\Middleware\IsSeller;
use App\Http\Middleware\IsShipper;
use App\Http\Middleware\RecordHttpMetrics;
use App\Http\Middleware\RedirectRoleSettings;
use App\Http\Middleware\SetLocale;
use App\Providers\AppServiceProvider;
use App\Providers\AuthServiceProvider;
use App\Providers\EventServiceProvider;
use App\Providers\MailServiceProvider;
use App\Providers\SettingsServiceProvider;
use Illuminate\Broadcasting\BroadcastServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;

// Load cURL configuration for SSL settings
require_once __DIR__.'/curl_config.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        AppServiceProvider::class,
        AuthServiceProvider::class,
        EventServiceProvider::class,
        MailServiceProvider::class,
        BroadcastServiceProvider::class,
        SettingsServiceProvider::class,
    ])
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function () {
            Route::group([], base_path('routes/health.php'));
            Route::middleware('web')->group(base_path('routes/admin.php'));
            Route::middleware('web')->group(base_path('routes/user.php'));
            Route::middleware('web')->group(base_path('routes/seller.php'));
            Route::middleware('web')->group(base_path('routes/shipper.php'));
            Route::middleware('web')->group(base_path('routes/chat.php'));
            Route::middleware('web')->group(base_path('routes/settings.php'));
        }
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Exclude CSRF for Buy Now routes and login
        // Laravel 13: validateCsrfTokens() được thay bằng preventRequestForgery()
        $middleware->preventRequestForgery(except: [
            'product/*/buy-now',
            'buy-now/checkout/*',
            'login',
            // Payment gateways call these server-to-server; they verify signatures internally
            'webhooks/*',
        ]);

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        // Prepended so the measurement wraps the whole request.
        $middleware->web(prepend: [
            RecordHttpMetrics::class,
        ]);
        $middleware->api(prepend: [
            RecordHttpMetrics::class,
        ]);
        $middleware->alias([
            'is_admin' => IsAdmin::class,
            'isSeller' => IsSeller::class,
            'isShipper' => IsShipper::class,
            'verified' => EnsureEmailIsVerifiedIfProvided::class, // Override default verified middleware
            'verified.optional' => EnsureEmailIsVerifiedIfProvided::class,
            'wallet.access' => EnsureWalletAccess::class,
            'role.settings.redirect' => RedirectRoleSettings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
