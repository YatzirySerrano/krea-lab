<?php

use App\Http\Middleware\AccesoErp;
use App\Http\Middleware\AsegurarUsuarioActivo;
use App\Http\Middleware\AsignarIdentificadorCorrelacion;
use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ImpedirIndexacionPrivada;
use App\Http\Middleware\LimitarAbuso;
use App\Support\PaginasError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/admin.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->prepend(AsignarIdentificadorCorrelacion::class);

        // CSP con nonce y cabeceras de seguridad en toda respuesta (docs/SECURITY.md §3).
        $middleware->append(CabecerasSeguridad::class);

        // Openpay autentica el webhook con HTTP Basic (docs/OPENPAY.md §9.3); no puede enviar el token CSRF.
        $middleware->validateCsrfTokens(except: ['webhooks/openpay']);

        $middleware->alias([
            'erp' => AccesoErp::class,
        ]);

        $middleware->web(append: [
            AsegurarUsuarioActivo::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ImpedirIndexacionPrivada::class,
            LimitarAbuso::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Páginas de error con la marca (403, 404, 419, 429, 500 y 503): app/Support/PaginasError.php.
        Inertia::handleExceptionsUsing(fn (ExceptionResponse $respuesta) => PaginasError::responder($respuesta));
    })->create();
