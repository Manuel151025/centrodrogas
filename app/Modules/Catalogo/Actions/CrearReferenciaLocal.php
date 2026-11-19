<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\AdvertenciaControlEspecial;
use App\Modules\Catalogo\Data\CumYRegistro;
use App\Modules\Catalogo\Data\DatosReferenciaLocal;
use App\Modules\Catalogo\Data\PrecioEscrito;
use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Crea una referencia local del maestro (HU-03.6, RF03-07): un medicamento
 * que la droguería necesita recibir y vender y que todavía no está en el
 * listado del INVIMA.
 *
 * - La crea el regente (`maestro.clasificar`, exclusivo: registro vigente).
 * - **Entra clasificada, no por la cola** (criterio 2): condición de venta,
 *   cadena de frío y precio máximo se deciden al crearla, con la misma regla
 *   de la lista de control especial que al clasificar (HU-03.2). Exige el
 *   registro sanitario y su vencimiento (no vencido): sin eso no se recibe.
 * - **Solo la ve la droguería que la creó** (criterio 1): `origen = local` y
 *   su `drogueria_id` (global scope del maestro). La base exige que una local
 *   tenga droguería y autor, y una del INVIMA ninguno.
 * - No duplica lo que ya está. El CUM es la llave: si ya está en el maestro
 *   del INVIMA, o en otra local de la droguería, se rechaza. El registro
 *   sanitario cubre varias presentaciones: si ya está (comparado sin espacios
 *   ni el prefijo «INVIMA»), se pide confirmar que es otra presentación.
 * - El CUM que se escriba (`cum_invima`, sin ceros a la izquierda, como lo
 *   trae el INVIMA) es el que se busca en cada importación para proponer
 *   fusionarla (criterio 3). Su `cum` propio es interno («LOCAL-…»): nunca
 *   choca con uno del INVIMA.
 * - Queda en la bitácora, con su clasificación y el motivo.
 */
final class CrearReferenciaLocal
{
    public function __construct(
        private readonly AdvertenciaControlEspecial $advertencia,
        private readonly DrogueriaActual $drogueria,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(DatosReferenciaLocal $datos, int $userId, DateTimeImmutable $hoy): CatalogoMaestro
    {
        $this->firmante->exigir($userId, 'Solo el regente con registro sanitario vigente crea referencias del maestro.', 'maestro.clasificar');

        $textos = $this->textos($datos);
        $vence = $this->vencimiento($datos->venceRegistro, $hoy);
        $cumInvima = $this->cum($datos->cumInvima);
        $precioMaximo = $this->precio($datos->precioMaximo);
        $motivo = trim((string) $datos->motivo) === '' ? null : mb_substr(trim((string) $datos->motivo), 0, 500);

        $enLaLista = $this->advertencia->para($textos['principio_activo']);
        if ($datos->condicion !== CondicionVenta::ControlEspecial && $enLaLista !== [] && $motivo === null) {
            throw ReferenciaLocalRechazada::controlEspecialSinMotivo($enLaLista);
        }

        return DB::transaction(function () use ($textos, $vence, $cumInvima, $precioMaximo, $motivo, $datos, $enLaLista, $userId): CatalogoMaestro {
            if ($cumInvima !== null) {
                $mismoCum = CatalogoMaestro::query()->where('cum', $cumInvima)->orWhere('cum_invima', $cumInvima)->first();
                if ($mismoCum !== null) {
                    throw ReferenciaLocalRechazada::yaEstaEnElMaestro('cum_invima', $mismoCum->nombre_comercial);
                }
            }
            if (! $datos->otraPresentacionDelMismoRegistro) {
                $mismoRegistro = CatalogoMaestro::query()
                    ->whereRaw(CumYRegistro::REGISTRO_NORMALIZADO_SQL.' = ?', [CumYRegistro::registro($textos['registro_sanitario'])])
                    ->first();
                if ($mismoRegistro !== null) {
                    throw ReferenciaLocalRechazada::mismoRegistro($mismoRegistro->nombre_comercial);
                }
            }

            $drogueriaId = $this->drogueria->id();
            $local = (new CatalogoMaestro)->forceFill([
                ...$textos,
                'cum' => 'LOCAL-'.$drogueriaId.'-'.Str::upper(Str::random(10)),
                'origen' => CatalogoMaestro::ORIGEN_LOCAL,
                'drogueria_id' => $drogueriaId,
                'cum_invima' => $cumInvima,
                'laboratorio' => $textos['titular_registro'],
                'estado_registro' => 'Vigente',
                'vence_registro' => $vence,
                'estado_cum' => 'Activo',
                'condicion_venta' => $datos->condicion,
                'requiere_cadena_frio' => $datos->requiereCadenaFrio,
                'precio_maximo_regulado' => $precioMaximo,
                'clasificado_at' => now(),
                'clasificado_por' => $userId,
                'creado_por' => $userId,
            ]);
            $local->save();

            $this->bitacora->registrar('catalogo_maestro.local_creada', $userId, 'catalogo_maestro', $local->id, [], [
                'registro_sanitario' => $local->registro_sanitario,
                'cum_invima' => $cumInvima,
                'condicion_venta' => $datos->condicion,
                'requiere_cadena_frio' => $datos->requiereCadenaFrio,
                'precio_maximo_regulado' => $precioMaximo,
                'en_lista_control_especial' => $enLaLista,
                'motivo' => $motivo,
            ]);

            return $local;
        });
    }

    /** @return array<string, string> */
    private function textos(DatosReferenciaLocal $datos): array
    {
        $campos = [
            'nombre_comercial' => [$datos->nombreComercial, 3, 255, 'el nombre comercial, como dice el empaque'],
            'principio_activo' => [$datos->principioActivo, 2, 2000, 'el principio activo'],
            'concentracion' => [$datos->concentracion, 1, 2000, 'la concentración (por ejemplo, 500 mg)'],
            'forma_farmaceutica' => [$datos->formaFarmaceutica, 3, 100, 'la forma farmacéutica (por ejemplo, tableta)'],
            'via_administracion' => [$datos->viaAdministracion, 3, 100, 'la vía de administración (por ejemplo, oral)'],
            'presentacion_comercial' => [$datos->presentacionComercial, 3, 800, 'la presentación (por ejemplo, caja por 30 tabletas)'],
            'titular_registro' => [$datos->titular, 3, 255, 'el titular del registro sanitario'],
            'registro_sanitario' => [$datos->registroSanitario, 5, 50, 'el número de registro sanitario del INVIMA'],
        ];

        $textos = [];
        foreach ($campos as $columna => [$valor, $minimo, $maximo, $que]) {
            $limpio = trim((string) preg_replace('/\s+/u', ' ', $valor));
            if (mb_strlen($limpio) < $minimo || mb_strlen($limpio) > $maximo) {
                throw ReferenciaLocalRechazada::dato($columna, "Escriba {$que}.");
            }
            $textos[$columna] = $columna === 'registro_sanitario' ? mb_strtoupper($limpio) : $limpio;
        }

        return $textos;
    }

    private function vencimiento(string $vence, DateTimeImmutable $hoy): string
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $vence);
        if ($fecha === false || $fecha->format('Y-m-d') !== $vence) {
            throw ReferenciaLocalRechazada::dato('vence_registro', 'Escriba hasta cuándo es vigente el registro sanitario.');
        }
        if ($vence < $hoy->format('Y-m-d')) {
            throw ReferenciaLocalRechazada::dato('vence_registro', 'Ese registro sanitario ya venció: no se puede recibir ni vender.');
        }

        return $vence;
    }

    private function cum(?string $cum): ?string
    {
        $cum = trim((string) $cum);
        if ($cum === '') {
            return null;
        }
        if (preg_match('/^\d{1,12}-\d{1,3}$/', $cum) !== 1) {
            throw ReferenciaLocalRechazada::dato('cum_invima', 'El CUM se escribe como expediente-consecutivo, por ejemplo 20077715-1. Si no lo conoce, déjelo vacío.');
        }

        return CumYRegistro::cum($cum);
    }

    private function precio(?string $valor): ?string
    {
        try {
            return PrecioEscrito::aTexto($valor);
        } catch (InvalidArgumentException) {
            throw ReferenciaLocalRechazada::dato('precio_maximo', 'Escriba el precio máximo regulado en pesos, o déjelo vacío si no tiene.');
        }
    }
}
