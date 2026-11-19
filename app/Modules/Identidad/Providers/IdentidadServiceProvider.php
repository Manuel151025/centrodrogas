<?php

namespace App\Modules\Identidad\Providers;

use App\Modules\Identidad\Console\ComandoCrearAdministrador;
use App\Modules\Identidad\Console\ComandoRestablecerContrasena;
use App\Modules\Identidad\Consultas\ConsultaPersonalSanitarioEloquent;
use App\Modules\Identidad\Consultas\DocumentosLegales;
use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Identidad\Http\Middleware\ExigirDosPasos;
use App\Modules\Identidad\Http\Middleware\ExigirPermiso;
use App\Modules\Identidad\Http\Middleware\SoloPersonalActivo;
use App\Modules\Identidad\Listeners\AuditarAcceso;
use App\Modules\Identidad\Models\User;
use App\Modules\Identidad\Seguridad\HuellaDocumento;
use App\Modules\Identidad\Seguridad\RespuestaUniformeDeRecuperacion;
use App\Modules\Identidad\Seguridad\RespuestaUniformeDeRestablecimiento;
use App\Modules\Identidad\Seguridad\RestablecerClave;
use App\Support\ModuleServiceProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;

/**
 * Usuarios, roles y permisos, personal sanitario, direcciones, consentimientos
 * y el ingreso del personal (Fortify, ADR-13).
 */
class IdentidadServiceProvider extends ModuleServiceProvider
{
    /** RF01-10: cinco intentos por minuto desde un mismo lugar. */
    public const INTENTOS_POR_MINUTO = 5;

    /** Tope por cuenta, venga de donde venga: frena un ataque repartido entre muchas IP. */
    public const INTENTOS_POR_CUENTA_POR_MINUTO = 20;

    /** Tope general de las rutas de acceso (ingreso, recuperación, confirmación) por persona o IP. */
    public const PETICIONES_DE_ACCESO_POR_MINUTO = 30;

    private static ?string $hashDeRelleno = null;

    protected function registrarBindings(): void
    {
        $this->app->bind(ConsultaPersonalSanitario::class, ConsultaPersonalSanitarioEloquent::class);

        $this->app->singleton(HuellaDocumento::class, fn () => new HuellaDocumento(config('identidad.clave_huella_documento')));

        $this->app->singleton(DocumentosLegales::class, fn () => new DocumentosLegales($this->rutaDelModulo('Resources/legal')));

        // Recuperar la contraseña responde igual exista o no el correo, y sirva o no el enlace.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, RespuestaUniformeDeRecuperacion::class);
        $this->app->bind(FailedPasswordResetResponse::class, RespuestaUniformeDeRestablecimiento::class);
    }

    protected function eventos(): array
    {
        return [
            Login::class => [AuditarAcceso::class],
            TwoFactorAuthenticationEnabled::class => [AuditarAcceso::class],
            TwoFactorAuthenticationConfirmed::class => [AuditarAcceso::class],
            TwoFactorAuthenticationDisabled::class => [AuditarAcceso::class],
            RecoveryCodesGenerated::class => [AuditarAcceso::class],
        ];
    }

    protected function arrancar(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComandoCrearAdministrador::class, ComandoRestablecerContrasena::class]);
        }

        // Una sola política de contraseñas (doc 07 #9): la del administrador.
        Password::defaults(fn () => Password::min(12));

        $this->configurarIngreso();
        $this->configurarLimites();
        $this->configurarPanel();
    }

    /**
     * La pila de seguridad del panel, en un solo lugar, para que cada módulo
     * monte sus pantallas con `Route::middleware(['panel', 'permiso:…'])`.
     *
     * Livewire vuelve a aplicar en cada acción (/livewire/update) solo los
     * middlewares de su lista: los de aquí se agregan, o una acción de un
     * componente se saltaría lo que exige la ruta que lo mostró.
     */
    private function configurarPanel(): void
    {
        $router = $this->app['router'];

        $router->middlewareGroup('panel', ['auth', 'auth.session', SoloPersonalActivo::class, ExigirDosPasos::class]);
        $router->aliasMiddleware('permiso', ExigirPermiso::class);

        Livewire::addPersistentMiddleware([
            AuthenticateSession::class,
            SoloPersonalActivo::class,
            ExigirDosPasos::class,
            ExigirPermiso::class,
        ]);
    }

    private function configurarIngreso(): void
    {
        Fortify::loginView(fn () => view('identidad::acceso.ingresar'));
        Fortify::twoFactorChallengeView(fn () => view('identidad::acceso.dos-pasos'));
        Fortify::confirmPasswordView(fn () => view('identidad::acceso.confirmar-clave'));
        Fortify::requestPasswordResetLinkView(fn () => view('identidad::acceso.olvide-clave'));
        Fortify::resetPasswordView(fn (Request $request) => view('identidad::acceso.restablecer-clave', ['request' => $request]));
        Fortify::resetUserPasswordsUsing(RestablecerClave::class);

        // Al panel solo entra quien User::puedeEntrarAlPanel() (personal activo;
        // el ámbito ya deja fuera al de otra droguería). El mensaje de error es
        // el mismo en todos los casos: no dice cuál falló.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = (string) $request->input('email');

            // La columna compara sin tildes ni mayúsculas (utf8mb4_unicode_ci):
            // «vendédor@» encontraría a «vendedor@» y, como el limitador cuenta
            // por el texto escrito, cada variante tendría sus propios cinco
            // intentos. Solo vale el correo exacto (ya en minúsculas, por
            // fortify.lowercase_usernames).
            $usuario = User::query()->where('email', $email)->get()->first(fn (User $candidato): bool => $candidato->email === $email);

            // Siempre se verifica una contraseña, exista o no la cuenta: si no,
            // el tiempo de respuesta diría qué correos son de personal.
            $claveValida = Hash::check((string) $request->input('password'), $usuario?->password ?? self::hashDeRelleno());

            return $usuario !== null && $claveValida && $usuario->puedeEntrarAlPanel() ? $usuario : null;
        });
    }

    private function configurarLimites(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = mb_strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(self::INTENTOS_POR_MINUTO)->by('ingreso|'.$email.'|'.$request->ip()),
                Limit::perMinute(self::INTENTOS_POR_CUENTA_POR_MINUTO)->by('ingreso|'.$email),
            ];
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(self::INTENTOS_POR_MINUTO)
            ->by('dos-pasos|'.($request->session()->get('login.id') ?? $request->ip())));

        // Confirmar la contraseña abre la configuración de los dos pasos: con
        // una sesión robada, sin límite, se adivinaría la contraseña.
        RateLimiter::for('confirmar-clave', fn (Request $request) => Limit::perMinute(self::INTENTOS_POR_MINUTO)
            ->by('confirmar-clave|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('acceso', fn (Request $request) => Limit::perMinute(self::PETICIONES_DE_ACCESO_POR_MINUTO)
            ->by('acceso|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    /** Un hash de verdad, del mismo costo, para comparar cuando la cuenta no existe. */
    private static function hashDeRelleno(): string
    {
        return self::$hashDeRelleno ??= Hash::make(Str::random(40));
    }
}
