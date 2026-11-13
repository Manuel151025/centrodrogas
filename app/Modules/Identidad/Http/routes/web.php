<?php

use App\Modules\Identidad\Http\Controllers\PanelController;
use App\Modules\Identidad\Http\Middleware\SoloPersonalActivo;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;

/*
 * El panel del personal (ADR-13). Ingresar, salir, los dos pasos y la
 * recuperación de contraseña son rutas de Fortify; aquí, lo del panel.
 *
 * - auth.session: cambiar la contraseña cierra las demás sesiones abiertas.
 * - SoloPersonalActivo: en cada petición, no solo al ingresar.
 * - Seguridad queda fuera de ExigirDosPasos: es adonde se manda a configurarlos.
 */

Route::middleware(['auth', 'auth.session', SoloPersonalActivo::class])->prefix('panel')->name('panel.')->group(function () {
    Route::get('/seguridad', [PanelController::class, 'seguridad'])->name('seguridad');
});

// El grupo `panel` (IdentidadServiceProvider) suma ExigirDosPasos a lo de arriba.
Route::middleware('panel')->prefix('panel')->name('panel.')->group(function () {
    Route::get('/', [PanelController::class, 'inicio'])->name('inicio');
});

/*
 * Rutas de Fortify que se reemplazan (estas se registran después y ganan):
 *
 * - Los códigos de recuperación y el secreto de los dos pasos se muestran una
 *   sola vez, en la pantalla de seguridad. Fortify los entrega en JSON a quien
 *   haya confirmado la contraseña en las últimas tres horas.
 * - Confirmar la contraseña, con límite de intentos: Fortify no lo trae.
 */
Route::middleware(['auth', SoloPersonalActivo::class])->group(function () {
    Route::get('/user/two-factor-recovery-codes', fn () => abort(404));
    Route::get('/user/two-factor-secret-key', fn () => abort(404));

    Route::post('/user/confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:confirmar-clave')
        ->name('password.confirm.store');
});
