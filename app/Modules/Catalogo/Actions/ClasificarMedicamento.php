<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\AdvertenciaControlEspecial;
use App\Modules\Catalogo\Exceptions\ClasificacionRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Valores\Pesos;
use App\Support\Auditoria\Bitacora;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * El regente decide cómo se vende un medicamento del maestro (HU-03.2):
 * condición de venta (R01–R03), cadena de frío (R10) y precio máximo regulado
 * (R05). Desde ese momento deja de estar *por clasificar* y el motor lo deja
 * publicar y vender según lo decidido.
 *
 * - Es una decisión sanitaria: la acción misma exige `maestro.clasificar` a
 *   quien la firma (solo el regente con registro vigente), no solo la ruta.
 * - Bloqueo optimista (regla 9): se guarda solo si la fila sigue en la
 *   `version` que el regente vio. Si la importación del INVIMA la cambió
 *   mientras tanto, se rechaza: el regente decidiría sobre datos que no vio.
 * - Hace falta un motivo escrito para clasificar fuera de control especial
 *   algo que contiene un principio de la lista, o que era de control especial.
 * - Clasificar otra vez algo ya clasificado se puede (el regente corrige), y
 *   queda en la bitácora con lo que había antes.
 */
final class ClasificarMedicamento
{
    public function __construct(
        private readonly AdvertenciaControlEspecial $advertencia,
        private readonly Bitacora $bitacora,
    ) {}

    public function handle(
        int $maestroId,
        int $versionVista,
        CondicionVenta $condicion,
        bool $requiereCadenaFrio,
        ?string $precioMaximo,
        int $userId,
        ?string $motivo = null,
    ): CatalogoMaestro {
        $this->exigirPermiso($userId);

        $precioMaximo = $this->precio($precioMaximo);
        $motivo = trim((string) $motivo) === '' ? null : mb_substr(trim((string) $motivo), 0, 500);

        return DB::transaction(function () use ($maestroId, $versionVista, $condicion, $requiereCadenaFrio, $precioMaximo, $userId, $motivo): CatalogoMaestro {
            $maestro = CatalogoMaestro::query()->lockForUpdate()->findOrFail($maestroId);

            if ($maestro->version !== $versionVista) {
                throw ClasificacionRechazada::cambioMientrasTanto();
            }

            $enLaLista = $this->advertencia->para($maestro->principio_activo);
            $eraControlEspecial = $maestro->condicion_venta === CondicionVenta::ControlEspecial;

            if ($condicion !== CondicionVenta::ControlEspecial && $motivo === null) {
                if ($enLaLista !== []) {
                    throw ClasificacionRechazada::controlEspecialSinMotivo($enLaLista);
                }
                if ($eraControlEspecial) {
                    throw ClasificacionRechazada::dejaDeSerControlEspecialSinMotivo();
                }
            }

            $antes = $this->clasificacion($maestro);

            $maestro->forceFill([
                'condicion_venta' => $condicion,
                'requiere_cadena_frio' => $requiereCadenaFrio,
                'precio_maximo_regulado' => $precioMaximo,
                'clasificado_at' => now(),
                'clasificado_por' => $userId,
                'version' => $maestro->version + 1,
            ])->save();

            $this->bitacora->registrar('catalogo_maestro.clasificado', $userId, 'catalogo_maestro', $maestro->id, $antes, [
                ...$this->clasificacion($maestro),
                'en_lista_control_especial' => $enLaLista,
                'motivo' => $motivo,
            ]);

            return $maestro;
        });
    }

    /**
     * Quien firma tiene que poder firmar, también si la acción se llama desde
     * otro lado que no sea la pantalla. El usuario se busca por el proveedor de
     * autenticación: Catalogo no conoce el modelo de Identidad.
     */
    private function exigirPermiso(int $userId): void
    {
        $usuario = Auth::guard('web')->getProvider()->retrieveById($userId);

        if ($usuario === null || ! Gate::forUser($usuario)->allows('maestro.clasificar')) {
            throw new AuthorizationException('Solo el regente con registro sanitario vigente clasifica medicamentos.');
        }
    }

    /** @return array<string, mixed> */
    private function clasificacion(CatalogoMaestro $maestro): array
    {
        return [
            'condicion_venta' => $maestro->condicion_venta,
            'requiere_cadena_frio' => $maestro->requiere_cadena_frio,
            'precio_maximo_regulado' => $maestro->precio_maximo_regulado,
            'clasificado' => ! $maestro->porClasificar(),
        ];
    }

    /**
     * El formato lo decide Pesos (Shared), en un solo lugar; aquí solo se
     * acepta la coma decimal que ofrece un teclado en español («12500,50»),
     * nunca como separador de miles («12,500» se rechaza). Vacío: sin precio
     * regulado. Como texto, nunca como float (regla 13).
     */
    private function precio(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        if (preg_match('/^\d+,\d{1,2}\z/', $valor) === 1) {
            $valor = str_replace(',', '.', $valor);
        }

        try {
            $pesos = Pesos::desde($valor);
        } catch (InvalidArgumentException) {
            throw ClasificacionRechazada::precioMaximoInvalido();
        }

        if ($pesos->centavos === 0) {
            throw ClasificacionRechazada::precioMaximoInvalido();
        }

        return $pesos->enTexto();
    }
}
