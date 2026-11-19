<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\IndiceDePalabras;
use App\Modules\Catalogo\Data\ResultadoImportacionMaestro;
use App\Modules\Catalogo\Exceptions\ImportacionEnCurso;
use App\Modules\Catalogo\Importacion\AvisosDelInvima;
use App\Modules\Catalogo\Importacion\LectorCumInvima;
use App\Modules\Catalogo\Models\AvisoInvima;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
 * La actualización de cada mes (HU-03.5, RF03-06):
 * - Si cambia el estado del registro o del CUM (de «Vigente» a «Vencido», por
 *   ejemplo), queda en la bitácora y el regente de cada droguería que tenga
 *   un producto con esa presentación recibe un aviso en el panel. Si se puede
 *   vender con un registro vencido sigue esperando la asesoría legal: aquí
 *   solo se garantiza que el regente se entere.
 * - Lo que deja de figurar en el listado de vigentes no se borra (lo usan
 *   productos, actas y movimientos): se marca `ausente_desde` y también avisa.
 *   Lleva su motivo (inactivo, institucional, muestra médica o ya no figura);
 *   un error de datos no lo marca. Lo ausente deja de estar vigente para la
 *   recepción (`registroVigenteEn`). Si vuelve a figurar, se limpia y sus
 *   avisos de ausencia sin ver se dan por resueltos. Un archivo cortado no
 *   puede marcar medio maestro como ausente: si falta más del 10 % de lo que
 *   figuraba, no se marca nada, queda en la bitácora y en el log, y el
 *   regente lo ve en el panel.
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

    /** Las que, si cambian, avisan al regente (HU-03.5). */
    private const COLUMNAS_DE_ESTADO = ['estado_registro', 'estado_cum'];

    /** Si falta más que esto de lo que figuraba, el archivo se trata como cortado y no se marca nada ausente. */
    public const MAXIMO_AUSENTES = 0.10;

    /** Las que, si cambian, hacen que la clasificación del regente ya no valga. */
    private const COLUMNAS_CLINICAS = ['principio_activo', 'concentracion', 'forma_farmaceutica', 'via_administracion'];

    public function __construct(
        private readonly LectorCumInvima $lector,
        private readonly Bitacora $bitacora,
        private readonly IndiceDePalabras $indice,
        private readonly RetirarPublicacionesInvalidas $retirar,
        private readonly AvisosDelInvima $avisos,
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
        $creadas = $actualizadas = $reclasificar = $procesadas = $estados = 0;
        $vistos = [];

        $escribirBloque = function (array $bloque) use (&$creadas, &$actualizadas, &$reclasificar, &$procesadas, &$estados, $total, $avance, $userId): void {
            [$nuevas, $cambiadas, $vuelven, $conEstado] = DB::transaction(function () use ($bloque, $userId): array {
                $conteo = $this->escribir($bloque, $userId);

                $this->bitacora->registrar('catalogo_maestro.bloque_importado', $userId, 'catalogo_maestro', 'invima', despues: [
                    'presentaciones' => count($bloque),
                    'creadas' => $conteo[0],
                    'actualizadas' => $conteo[1],
                    'vuelven_a_clasificar' => $conteo[2],
                    'estados_cambiados' => $conteo[3],
                ]);

                return $conteo;
            });

            $creadas += $nuevas;
            $actualizadas += $cambiadas;
            $reclasificar += $vuelven;
            $estados += $conEstado;
            $procesadas += count($bloque);

            if ($avance !== null) {
                $avance($procesadas, $total);
            }
        };

        $bloque = [];
        foreach ($lectura->presentaciones as $cum => $presentacion) {
            $bloque[$cum] = $presentacion;
            $vistos[$cum] = true;

            if (count($bloque) === self::TAMANO_BLOQUE) {
                $escribirBloque($bloque);
                $bloque = [];
            }
        }

        if ($bloque !== []) {
            $escribirBloque($bloque);
        }

        [$ausentes, $archivoCortado] = $this->marcarAusentes($vistos, $lectura->motivosDeAusencia, $userId);
        $fusiones = $this->proponerFusiones($userId);

        $resultado = new ResultadoImportacionMaestro(
            $lectura->filasLeidas, $total, $creadas, $actualizadas, $total - $creadas - $actualizadas,
            $reclasificar, $lectura->excluidas, $lectura->omitidas, $estados, $ausentes, $archivoCortado, $fusiones,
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
            'estados_cambiados' => $resultado->estadosCambiados,
            'ausentes' => $resultado->ausentes,
            'ausentes_sin_marcar_por_archivo_cortado' => $resultado->archivoCortado,
            'fusiones_propuestas' => $resultado->fusionesPropuestas,
        ]);

        return $resultado;
    }

    /**
     * @param  array<string, array<string, string|null>>  $bloque  por CUM
     * @return array{int, int, int, int} creadas, actualizadas, las que vuelven a clasificar y las que cambiaron de estado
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
            ->get(['id', 'cum', 'condicion_venta', 'clasificado_at', 'ausente_desde', ...self::COLUMNAS_INVIMA])
            ->keyBy('cum');

        $ahora = now();
        $nuevas = $paraIndexar = [];
        $cambiadas = $vuelven = 0;
        $queVuelven = [];
        $estados = [];
        $reaparecen = [];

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

            // Si había dejado de figurar y vuelve, ya no está ausente.
            if ($actual->ausente_desde !== null) {
                $cambios['ausente_desde'] = null;
            }

            if ($cambios === []) {
                continue;
            }

            if (array_intersect_key($cambios, array_flip(self::COLUMNAS_DE_ESTADO)) !== []) {
                $estados[$actual->id] = [
                    'antes' => array_combine(self::COLUMNAS_DE_ESTADO, array_map(fn (string $c): ?string => $this->comoTexto($actual, $c), self::COLUMNAS_DE_ESTADO)),
                    'despues' => array_combine(self::COLUMNAS_DE_ESTADO, array_map(fn (string $c): ?string => array_key_exists($c, $cambios) ? $cambios[$c] : $this->comoTexto($actual, $c), self::COLUMNAS_DE_ESTADO)),
                ];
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

            // Volver a figurar no cambia nada de lo que el regente clasifica: sin subir `version`.
            $soloVuelve = array_keys($cambios) === ['ausente_desde'];
            CatalogoMaestro::query()->whereKey($actual->id)->update([...$cambios, 'updated_at' => $ahora, ...($soloVuelve ? [] : ['version' => DB::raw('version + 1')])]);
            if ($actual->ausente_desde !== null) {
                $reaparecen[] = $actual->id;
            }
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

        // El cambio de estado del registro: a la bitácora, y un aviso al regente de cada droguería que lo vende.
        foreach ($estados as $maestroId => $estado) {
            $this->bitacora->registrar('catalogo_maestro.estado_cambiado', $userId, 'catalogo_maestro', $maestroId, $estado['antes'], $estado['despues']);
        }
        $this->avisos->crear(AvisoInvima::ESTADO_CAMBIADO, $estados);

        // Lo que vuelve a figurar: sus avisos de ausencia sin ver ya no son ciertos.
        $this->avisos->resolverAusencias($reaparecen);

        return [count($nuevas), $cambiadas, $vuelven, count($estados)];
    }

    /**
     * Lo que figuraba y ya no está entre lo vendible del archivo queda marcado
     * `ausente_desde` hoy, con su motivo (inactivo, institucional, muestra
     * médica o que ya no figura), su constancia y su aviso; no se borra. Un
     * CUM inactivo queda además con `estado_cum` «Inactivo». Lo que no entró
     * por un error de datos (filas que no se pudieron leer) no se marca: no es
     * un cambio del INVIMA. Si falta más del 10 % de lo que figuraba, el
     * archivo se trata como cortado y no se marca nada. No sube `version`: no
     * cambia nada de lo que el regente clasifica.
     *
     * @param  array<string, true>  $vistos  los CUM vendibles del archivo
     * @param  array<string, string>  $motivos  por qué no entró un CUM que sí está en el archivo
     * @return array{int, bool} cuántos quedaron ausentes y si el archivo pareció cortado
     */
    private function marcarAusentes(array $vistos, array $motivos, ?int $userId): array
    {
        // Solo lo del INVIMA: una referencia local no viene en el archivo y no está ausente (HU-03.6).
        $figuraban = CatalogoMaestro::query()->where('origen', CatalogoMaestro::ORIGEN_INVIMA)->whereNull('ausente_desde')->pluck('id', 'cum')->all();
        $faltan = array_filter(
            array_diff_key($figuraban, $vistos),
            fn (string $cum): bool => ($motivos[$cum] ?? null) !== LectorCumInvima::DATOS_INCOMPLETOS,
            ARRAY_FILTER_USE_KEY,
        );
        if ($faltan === []) {
            return [0, false];
        }

        if (count($faltan) > self::MAXIMO_AUSENTES * count($figuraban)) {
            $this->bitacora->registrar('catalogo_maestro.ausentes_sin_marcar', $userId, 'catalogo_maestro', 'invima', despues: [
                'figuraban' => count($figuraban),
                'faltan' => count($faltan),
                'motivo' => 'Falta más del 10 %: el archivo parece cortado. Revise la descarga y vuelva a importar.',
            ]);
            Log::warning('Importación del maestro INVIMA: el archivo parece cortado; no se marcó nada como ausente.', ['figuraban' => count($figuraban), 'faltan' => count($faltan)]);

            return [0, true];
        }

        $hoy = now()->toDateString();
        $marcados = 0;
        foreach (array_chunk($faltan, self::TAMANO_BLOQUE, true) as $grupo) {
            $marcados += DB::transaction(function () use ($grupo, $motivos, $hoy, $userId): int {
                $maestros = CatalogoMaestro::query()->whereKey(array_values($grupo))->lockForUpdate()->get(['id', 'cum', 'estado_registro', 'estado_cum']);

                $avisos = [];
                foreach ($maestros as $maestro) {
                    $motivo = $motivos[$maestro->cum] ?? 'no_figura';
                    $antes = ['estado_registro' => $maestro->estado_registro, 'estado_cum' => $maestro->estado_cum];
                    $despues = ['ausente_desde' => $hoy, 'motivo' => $motivo];
                    $cambios = ['ausente_desde' => $hoy, 'updated_at' => now()];
                    if ($motivo === LectorCumInvima::AUSENTE_INACTIVO) {
                        $cambios['estado_cum'] = $despues['estado_cum'] = 'Inactivo';
                    }
                    CatalogoMaestro::query()->whereKey($maestro->id)->update($cambios);

                    $this->bitacora->registrar('catalogo_maestro.ausente', $userId, 'catalogo_maestro', $maestro->id, $antes, $despues);
                    $avisos[$maestro->id] = ['antes' => $antes, 'despues' => $despues];
                }
                $this->avisos->crear(AvisoInvima::AUSENTE, $avisos);

                return $maestros->count();
            });
        }

        return [$marcados, false];
    }

    /**
     * Las referencias locales cuyo CUM declarado ya trae el INVIMA (HU-03.6,
     * criterio 3): se propone fusionarlas y el regente de su droguería
     * confirma. De todas las droguerías: la importación corre en nombre de
     * una, pero cada local es de la suya. Una propuesta ya hecha no se repite.
     */
    private function proponerFusiones(?int $userId): int
    {
        $locales = CatalogoMaestro::withoutGlobalScope('visibles')
            ->where('origen', CatalogoMaestro::ORIGEN_LOCAL)
            ->whereNotNull('cum_invima')
            ->whereNull('fusion_propuesta_con')
            ->whereNull('fusionada_con')
            ->get(['id', 'drogueria_id', 'cum_invima']);
        if ($locales->isEmpty()) {
            return 0;
        }

        $delInvima = CatalogoMaestro::withoutGlobalScope('visibles')
            ->where('origen', CatalogoMaestro::ORIGEN_INVIMA)
            ->whereIn('cum', $locales->pluck('cum_invima')->unique()->values()->all())
            ->pluck('id', 'cum');

        $propuestas = 0;
        foreach ($locales as $local) {
            $invimaId = $delInvima[$local->cum_invima] ?? null;
            if ($invimaId === null) {
                continue;
            }
            // La propuesta y su constancia, juntas.
            DB::transaction(function () use ($local, $invimaId, $userId): void {
                CatalogoMaestro::withoutGlobalScope('visibles')->whereKey($local->id)->update(['fusion_propuesta_con' => $invimaId, 'updated_at' => now()]);
                $this->bitacora->registrar('catalogo_maestro.fusion_propuesta', $userId, 'catalogo_maestro', $local->id, [], [
                    'con' => $invimaId,
                    'cum' => $local->cum_invima,
                ], $local->drogueria_id);
            });
            $propuestas++;
        }

        return $propuestas;
    }

    /** El valor guardado, en la misma forma en que lo entrega el lector. */
    private function comoTexto(CatalogoMaestro $maestro, string $columna): ?string
    {
        $valor = $maestro->getRawOriginal($columna);

        return $valor === null ? null : (string) $valor;
    }
}
