<?php

namespace App\Modules\Identidad\Listeners;

use App\Support\Auditoria\Bitacora;
use Illuminate\Auth\Events\Login;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/**
 * Lo que cambia quién puede entrar con una cuenta queda en la bitácora
 * (RF02-05): cada ingreso y cada cambio de la verificación en dos pasos.
 *
 * Los intentos fallidos no: Fortify no dice de quién eran sin revelar si el
 * correo existe, y guardar el correo escrito sería guardar datos personales de
 * cualquiera que se equivoque. Los frena el límite de intentos.
 */
final class AuditarAcceso
{
    private const ACCIONES = [
        Login::class => 'usuario.ingreso',
        TwoFactorAuthenticationEnabled::class => 'usuario.dos_pasos_iniciados',
        TwoFactorAuthenticationConfirmed::class => 'usuario.dos_pasos_activados',
        TwoFactorAuthenticationDisabled::class => 'usuario.dos_pasos_desactivados',
        RecoveryCodesGenerated::class => 'usuario.codigos_recuperacion_generados',
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    public function handle(Login|TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|RecoveryCodesGenerated $evento): void
    {
        $id = $evento->user->getAuthIdentifier();

        $this->bitacora->registrar(self::ACCIONES[$evento::class], $id, 'usuario', $id);
    }
}
