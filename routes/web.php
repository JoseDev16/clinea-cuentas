<?php

use App\Http\Controllers\AgentesController;
use App\Http\Controllers\AltasController;
use App\Http\Controllers\ConfigurarController;
use App\Http\Controllers\ContratarController;
use App\Http\Controllers\CuentasController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\SesionController;
use App\Http\Controllers\WompiWebhookController;
use App\Support\PasosAlta;
use Illuminate\Support\Facades\Route;

// En producción nginx solo manda a Laravel /contratar y /cuentas; lo demás
// de clinea.app es la landing estática.
Route::get('/', fn () => redirect()->route('cuentas.index'));

Route::get('/contratar', fn () => redirect()->away('https://clinea.app/#planes'));
Route::post('/contratar', [ContratarController::class, 'store'])
    ->middleware('throttle:contratar')
    ->name('contratar');

// «Prueba gratis» de la landing.
Route::get('/demo', fn () => redirect()->away('https://clinea.app/#demo'));
Route::post('/demo', [DemoController::class, 'store'])
    ->middleware('throttle:demo')
    ->name('demo');

// Wompi avisa aquí de cada pago de los enlaces de Honduras y Guatemala (va
// bajo /cuentas porque nginx solo manda a Laravel /contratar, /demo y /cuentas).
Route::post('/cuentas/wompi/webhook', WompiWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('wompi.webhook');

// FSTUDIOS Agentes pregunta qué se sabe de un teléfono (demos y si es cliente).
Route::get('/cuentas/api/contacto', [AgentesController::class, 'contacto'])
    ->middleware('throttle:60,1')
    ->name('agentes.contacto');
Route::post('/cuentas/api/demo', [AgentesController::class, 'crearDemo'])
    ->middleware('throttle:20,1')
    ->name('agentes.demo');

// «Configura tu clínica»: el doctor llena los datos de su instancia con un
// enlace privado (la clave va en la dirección).
Route::prefix('cuentas/configurar')->middleware('throttle:configurar')->controller(ConfigurarController::class)->group(function () {
    Route::get('/letra/{peso}', 'fuente')->where('peso', 'Regular|Medium|SemiBold|Bold')->name('configurar.fuente');
    // Se aceptan claves incompletas para poder explicarle que copió mal el enlace.
    Route::prefix('{token}')->where(['token' => '[A-Za-z0-9]{10,64}'])->group(function () {
        Route::get('/', 'inicio')->name('configurar');
        Route::get('/logo', 'logo')->name('configurar.logo');
        Route::post('/logo', 'subirLogo')->middleware('throttle:configurar-logo');
        Route::delete('/logo', 'quitarLogo');
        Route::post('/enviar', 'enviar')->name('configurar.enviar');
        Route::get('/{paso}', 'paso')->whereIn('paso', [...array_keys(PasosAlta::PASOS), 'revisar'])->name('configurar.paso');
        Route::post('/{paso}', 'guardar')->whereIn('paso', array_keys(PasosAlta::PASOS));
    });
});

Route::prefix('cuentas')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/entrar', [SesionController::class, 'create'])->name('login');
        Route::post('/entrar', [SesionController::class, 'store'])->middleware('throttle:entrar');
    });

    Route::middleware('auth')->group(function () {
        Route::post('/salir', [SesionController::class, 'destroy'])->name('logout');
        Route::get('/', [CuentasController::class, 'index'])->name('cuentas.index');
        Route::get('/demos', [CuentasController::class, 'demos'])->name('cuentas.demos');
        Route::prefix('instancias')->controller(AltasController::class)->group(function () {
            Route::get('/', 'index')->name('altas.index');
            Route::post('/', 'store')->name('altas.store');
            Route::get('/{alta}', 'show')->name('altas.show');
            Route::get('/{alta}/logo', 'logo')->name('altas.logo');
            Route::post('/{alta}/crear', 'crear')->name('altas.crear');
            Route::post('/{alta}/enlace', 'enlace')->name('altas.enlace');
            Route::post('/{alta}/accesos', 'accesos')->name('altas.accesos');
            Route::post('/{alta}/anular', 'anular')->name('altas.anular');
        });
        Route::post('/{suscripcion}/formulario', [AltasController::class, 'desdeSuscripcion'])->name('cuentas.formulario');
        Route::get('/{suscripcion}', [CuentasController::class, 'show'])->name('cuentas.show');
        Route::post('/{suscripcion}/revisar', [CuentasController::class, 'revisar'])->name('cuentas.revisar');
        Route::post('/{suscripcion}/instancia', [CuentasController::class, 'instancia'])->name('cuentas.instancia');
        Route::post('/{suscripcion}/notas', [CuentasController::class, 'notas'])->name('cuentas.notas');
        Route::get('/{suscripcion}/bienvenida.pdf', [CuentasController::class, 'bienvenidaPdf'])->name('cuentas.bienvenida.pdf');
        Route::post('/{suscripcion}/bienvenida', [CuentasController::class, 'bienvenida'])->name('cuentas.bienvenida');
        Route::post('/{suscripcion}/cancelar', [CuentasController::class, 'cancelar'])->name('cuentas.cancelar');
    });
});
