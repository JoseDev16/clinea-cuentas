<?php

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
        // Los formularios de la landing (Contratar y Prueba gratis) vienen de
        // una página estática, que no tiene token CSRF; se protegen con chequeo
        // de Origin, campo trampa y límites (ver FormularioPublico).
        // «Configura tu clínica» se protege con la clave de su enlace: quien no
        // la tiene no puede armar la petición. Así el doctor puede dejar la
        // página abierta toda la tarde sin que se le venza al guardar.
        $middleware->validateCsrfTokens(except: ['contratar', 'demo', 'cuentas/wompi/webhook', 'cuentas/api/demo', 'cuentas/configurar/*']);
        $middleware->redirectUsersTo(fn () => route('cuentas.index'));
        $middleware->web(append: [\App\Http\Middleware\CabecerasSeguridad::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
