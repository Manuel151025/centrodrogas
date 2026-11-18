<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\IndiceDePalabras;
use App\Modules\Catalogo\Data\ResultadoImportacionMaestro;
use App\Modules\Catalogo\Exceptions\ImportacionEnCurso;
use App\Modules\Catalogo\Importacion\LectorCumInvima;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Carga en el maestro el CSV de CUM vigentes del INVIMA (HU-03.1, RF03-01).
 *
 * - Lo nuevo entra *por clasificar*: bajo fórmula y con cadena de frío, y
 *   mientras tanto no se vende ni se publica (el motor lo niega). La base no
 *   admite nada menos restrictivo para algo sin clasificar.
 * - Lo que ya existe solo se actualiza en las columnas que dicta el INVIMA, y
 *   solo si cambiaron: nunca la condición de venta, la cadena de frío ni el
 *   precio máximo. Importar dos veces el mismo archivo no cambia nada, ni
 *   siquiera `updated_at`.
 * - Si cambia un dato clínico de algo ya clasificado (principio activo,
 *   concentración, forma o vía: de tableta a inyectable, por ejemplo), vuelve
 *   a *por clasificar*: lo que el regente decidió era para otro producto.
 *   Si era de control especial, lo sigue siendo.
 * - Una sola importación a la vez, tanto en la cola como en la terminal: dos
 *   simultáneas se cruzaban en un deadlock a mitad de camino. Con el regente,
 *   que clasifica a la vez, se ordena con el bloqueo de filas y `version`.
 * - Por bloques, cada uno en su transacción y con su entrada en la bitácora
 *   dentro de ella: si la importación falla a mitad, todo lo escrito quedó
 *   auditado, y nada auditado quedó sin escribir.
 *
 * Qué pasa con lo que desaparece del archivo (una presentación que deja de
 * comercializarse) es HU-03.5.
 */
final class ImportarMaestroInvima
{
    public const TAMANO_BLOQUE = 500;

    public const CANDADO = 'importar-maestro-invima';

    /** Las columnas que dicta el INVIMA: las únicas que la importación actualiza. */
    public const COLUMNAS_INVIMA = [
        'registro_sanitario', 'expediente_invima', 'nombre_comercial', 'principio_activo', 'concentracion',
        'forma_farmaceutica', 'via_administracion', 'presentacion_comercial', 'laboratorio', 'titular_registro',
        'codigo_atc', 'estado_registro', 'vence_registro', 'estado_cum',
    ];

    /** Las que, si cambian, hacen que la clasificación del regente ya no valga. */
    private const COLUMNAS_CLINICAS = ['principio_activo', 'concentracion', 'forma_farmaceutica', 'via_administracion'];

    public function __construct(
        private readonly LectorCumInvima $lector,
        private readonly Bitacora $bitacora,
        private readonly IndiceDePalabras $indice,
        private readonly RetirarPublicacionesInvalidas $retirar,
    ) {}

    /** @param  (Closure(int $procesadas, int $total): void)|null  $avance */
    public function handle(string $ruta, ?int $userId, ?Closure $avance = null): ResultadoImportacionMaestro
    {
        // Más que el tope del job (280 s), pero no una hora: si un despliegue
        // corta la importación, el `finally` no corre y el candado queda tomado.
        $candado = Cache::lock(self::CANDADO, 600);

        if (! $candado->get()) {
            throw new ImportacionEnCurso;
        }

        try {
            return $this->importar($ruta, $userId, $avance);
        } finally {
            $candado->release();
        }
    }

    private function importar(string $ruta, ?int $userId, ?Closure $avance): ResultadoImportacionMaestro
    {
        $lectura = $this->lector->leer($ruta);
        $total = $lectura->total;
        $creadas = $actualizadas = $reclasificar = $procesadas = 0;

        $escribirBloque = function (array $bloque) use (&$creadas, &$actualizadas, &$reclasificar, &$procesadas, $total, $avance, $userId): void {
            [$nuevas, $cambiadas, $vuelven] = DB::transaction(function () use ($bloque, $userId): array {
                $conteo = $this->escribir($bloque, $userId);

                $this->bitacora->registrar('catalogo_maestro.bloque_importado', $userId, 'catalogo_maestro', 'invima', despues: [
                    'presentaciones' => count($bloque),
                    'creadas' => $conteo[0],
                    'actualizadas' => $conteo[1],
                    'vuelven_a_clasificar' => $conteo[2],
                ]);

                return $conteo;
            });

            $creadas += $nuevas;
            $actualizadas += $cambiadas;
            $reclasificar += $vuelven;
            $procesadas += count($bloque);

            if ($avance !== null) {
                $avance($procesadas, $total);
            }
        };

        $bloque = [];
        foreach ($lectura->presentaciones as $cum => $presentacion) {
            $bloque[$cum] = $presentacion;

            if (count($bloque) === self::TAMANO_BLOQUE) {
                $escribirBloque($bloque);
                $bloque = [];
            }
        }

        if ($bloque !== []) {
            $escribirBloque($bloque);
        }

        $resultado = new ResultadoImportacionMaestro(
            $lectura->filasLeidas, $total, $creadas, $actualizadas, $total - $creadas - $actualizadas,
            $reclasificar, $lectura->excluidas, $lectura->omitidas,
        );

        $this->bitacora->registrar('catalogo_maestro.importado', $userId, 'catalogo_maestro', 'invima', despues: [
            'filas_leidas' => $resultado->filasLeidas,
            'presentaciones' => $resultado->presentaciones,
            'creadas' => $resultado->creadas,
            'actualizadas' => $resultado->actualizadas,
            'sin_cambios' => $resultado->sinCambios,
            'vuelven_a_clasificar' => $resultado->vuelvenAClasificar,
            'excluidas_institucionales' => $resultado->excluidas,
            'filas_omitidas' => count($resultado->omitidas),
        ]);

        return $resultado;
    }

    /**
     * @param  array<string, array<string, string|null>>  $bloque  por CUM
     * @return array{int, int, int} creadas, actualizadas y las que vuelven a clasificar
     */
    private function escribir(array $bloque, ?int $userId): array
    {
        // Con lockForUpdate: el regente puede estar clasificando una de estas
        // filas. Sin bloquear, si confirma entre esta lectura y la escritura,
        // el importador decide con la fila vieja («por clasificar») y no
        // devuelve a clasificar lo que el regente acaba de decidir sobre datos
        // que ya cambiaron. Cada escritura sube `version`: la ficha del regente
        // que se abrió antes ya no puede guardar.
        $existentes = CatalogoMaestro::query()
            ->whereIn('cum', array_keys($bloque))
            ->lockForUpdate()
            ->get(['id', 'cum', 'condicion_venta', 'clasificado_at', ...self::COLUMNAS_INVIMA])
            ->keyBy('cum');

        $ahora = now();
        $nuevas = $paraIndexar = [];
        $cambiadas = $vuelven = 0;
        $queVuelven = [];

        foreach ($bloque as $cum => $datos) {
            $actual = $existentes->get($cum);

            if ($actual === null) {
                $nuevas[] = [...$datos,
                    'condicion_venta' => CondicionVenta::BajoFormula->value,
                    'requiere_cadena_frio' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];

                continue;
            }

            $cambios = array_filter(
                array_intersect_key($datos, array_flip(self::COLUMNAS_INVIMA)),
                fn ($valor, string $columna): bool => $valor !== $this->comoTexto($actual, $columna),
                ARRAY_FILTER_USE_BOTH,
            );

            if ($cambios === []) {
                continue;
            }

            if (! $actual->porClasificar() && array_intersect_key($cambios, array_flip(self::COLUMNAS_CLINICAS)) !== []) {
                $cambios += [
                    'condicion_venta' => $actual->condicion_venta === CondicionVenta::ControlEspecial
                        ? CondicionVenta::ControlEspecial->value
                        : CondicionVenta::BajoFormula->value,
                    'requiere_cadena_frio' => true,
                    'clasificado_at' => null,
                    'clasificado_por' => null,
                ];
                $vuelven++;
                $queVuelven[] = $actual->id;
            }

            CatalogoMaestro::query()->whereKey($actual->id)->update([...$cambios, 'updated_at' => $ahora, 'version' => DB::raw('version + 1')]);
            $cambiadas++;

            if (array_intersect_key($cambios, array_flip(IndiceDePalabras::CAMPOS)) !== []) {
                $paraIndexar[] = $actual->id;
            }
        }

        if ($nuevas !== []) {
            CatalogoMaestro::query()->insert($nuevas);
            array_push($paraIndexar, ...CatalogoMaestro::query()->whereIn('cum', array_column($nuevas, 'cum'))->pluck('id')->all());
        }

        // Sin eventos de Eloquent: el índice del buscador se reconstruye aquí,
        // en la misma transacción. También lo que siga sin palabras aunque no
        // haya cambiado (lo cargado antes de que existiera el buscador):
        // reimportar repara el índice.
        $paraIndexar = array_merge($paraIndexar, $this->indice->sinIndexar($existentes->pluck('id')->all()));
        $this->indice->reconstruir(array_values(array_unique($paraIndexar)));

        // Lo que vuelve a «por clasificar» sale de la tienda hasta que el regente lo revise (HU-04.5).
        $this->retirar->handle($queVuelven, $userId, 'El INVIMA cambió sus datos y el medicamento vuelve a clasificarse.');

        return [count($nuevas), $cambiadas, $vuelven];
    }

    /** El valor guardado, en la misma forma en que lo entrega el lector. */
    private function comoTexto(CatalogoMaestro $maestro, string $columna): ?string
    {
        $valor = $maestro->getRawOriginal($columna);

        return $valor === null ? null : (string) $valor;
    }
}
