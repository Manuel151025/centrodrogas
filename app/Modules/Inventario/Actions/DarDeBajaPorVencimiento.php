<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\BajaRechazada;
use App\Modules\Inventario\Models\ActaBaja;
use App\Modules\Inventario\Models\ActaBajaItem;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Da de baja los lotes que salieron de la venta por vida útil, al entregarlos
 * al gestor de residuos (HU-04.7, RF04-07; decisiones del regente).
 *
 * - La firma el regente (`inventario.dar_de_baja`, exclusivo: exige registro
 *   sanitario vigente). El acta guarda el número de ese registro.
 * - Cada lote: con unidades, disponible o vencido (uno bloqueado tiene su
 *   propio camino), fuera de la venta por vida útil (lo que todavía se vende
 *   no se da de baja), y tal como lo vio quien firma: la pantalla manda la
 *   `version` de cada lote y, si el lote cambió desde entonces (una venta, un
 *   ajuste), se rechaza. El acta no se corrige: no puede decir 12 unidades si
 *   al gestor se le entregaron las 10 que se veían. Se da de baja todo lo que
 *   queda del lote; si no coincide con lo que se entrega, primero se ajusta.
 * - El día de la entrega: no futuro, no de hace más de un año, y posterior al
 *   último día de venta de cada lote (antes todavía se vendía).
 * - Deja un acta inmutable (cabecera y un renglón por lote, con copia de lo
 *   que era), un movimiento `baja_vencimiento` por lote con el acta como
 *   documento, el lote en 0 y `vencido`, y una fila en la bitácora.
 * - Lo de control especial no se da de baja aquí: su destrucción tiene un
 *   trámite propio ante el Fondo Nacional de Estupefacientes (M16). Un
 *   producto que el catálogo ya no conoce (retirado, HU-04.9) sí, sea cual
 *   sea la fecha de su lote: ya no se vende y lo que quedó tiene que salir por
 *   algún lado. La misma regla usa el listado (`Vencimientos`).
 * - `clave`: la misma baja enviada dos veces devuelve la misma acta, antes o
 *   a la vez: la segunda encuentra los lotes cambiados (o choca con la clave)
 *   y, al buscar la clave fuera de la transacción, encuentra el acta. La misma
 *   clave con otros datos se rechaza.
 */
final class DarDeBajaPorVencimiento
{
    public const DOCUMENTO = 'acta_baja';

    private const INTENTOS_ANTE_DEADLOCK = 3;

    private const MAXIMO_DE_LOTES = 200;

    public function __construct(
        private readonly LotesVendibles $vendibles,
        private readonly ConsultaCatalogo $catalogo,
        private readonly ConsultaPersonalSanitario $personal,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    /**
     * @param  array<int, int>  $lotes  [lote_id => version que se vio]
     */
    public function handle(array $lotes, string $gestor, string $certificado, string $entregadoEl, string $clave, int $userId, DateTimeImmutable $hoy): ActaBaja
    {
        $this->firmante->exigir($userId, 'Solo el regente, con su registro sanitario vigente, da de baja los vencidos.', 'inventario.dar_de_baja');

        $vistos = [];
        foreach ($lotes as $id => $version) {
            $vistos[(int) $id] = (int) $version;
        }
        ksort($vistos);
        $loteIds = array_keys($vistos);
        if ($loteIds === [] || count($loteIds) > self::MAXIMO_DE_LOTES) {
            throw BajaRechazada::dato('lotes', 'Marque los lotes que entrega al gestor (hasta '.self::MAXIMO_DE_LOTES.' por acta).');
        }

        $gestor = trim((string) preg_replace('/\s+/u', ' ', $gestor));
        if (mb_strlen($gestor) < 3 || mb_strlen($gestor) > 150) {
            throw BajaRechazada::dato('gestor', 'Escriba el nombre del gestor de residuos que recibió los vencidos.');
        }
        // El acta no se borra y la ve todo el que ve el inventario: el nombre de la empresa, sin cédulas,
        // celulares ni correos. Un NIT (9 dígitos y el de verificación aparte) sí cabe.
        if (preg_match('/\d{10,}|@/', (string) preg_replace('/[\s.]/u', '', $gestor)) === 1) {
            throw BajaRechazada::dato('gestor', 'Escriba solo el nombre de la empresa gestora, sin cédulas, teléfonos ni correos: el acta no se borra.');
        }
        $certificado = trim($certificado);
        if (preg_match('/^[\p{L}\d][\p{L}\d \-\/.]{0,59}$/u', $certificado) !== 1) {
            throw BajaRechazada::dato('certificado', 'Escriba el número del certificado o la remisión del gestor (letras, números, guiones o barras).');
        }
        $entrega = DateTimeImmutable::createFromFormat('!Y-m-d', $entregadoEl);
        $dia = Lote::dia($hoy);
        if ($entrega === false || $entrega->format('Y-m-d') !== $entregadoEl || $entregadoEl > $dia || $entregadoEl < (new DateTimeImmutable($dia))->modify('-1 year')->format('Y-m-d')) {
            throw BajaRechazada::dato('entregado_el', 'Escriba el día en que se entregaron al gestor: no puede ser futuro ni de hace más de un año.');
        }

        $clave = trim($clave);
        if ($clave === '' || mb_strlen($clave) > 36) {
            throw BajaRechazada::dato('lotes', 'Falta la clave de la baja: vuelva a abrir la pantalla.');
        }
        $pedido = [$loteIds, $gestor, $certificado, $entregadoEl];

        try {
            return DB::transaction(function () use ($vistos, $loteIds, $gestor, $certificado, $entregadoEl, $clave, $userId, $hoy): ActaBaja {
                $registro = $this->personal->registroVigente($userId, $hoy)
                    ?? throw BajaRechazada::dato('lotes', 'Su registro sanitario no está vigente hoy: no puede firmar el acta.');

                // Por clave primaria y en orden de id, como el FEFO (doc 03 §8.1): solo record locks, siempre en el mismo orden.
                $lotes = Lote::query()->forceIndex('PRIMARY')->whereKey($loteIds)->orderBy('id')->lockForUpdate()->get();
                if ($lotes->count() !== count($loteIds)) {
                    throw BajaRechazada::dato('lotes', 'Alguno de los lotes no existe. Vuelva a abrir la lista.');
                }

                $noFarmaceuticos = array_flip($this->catalogo->noFarmaceuticos(array_values(array_unique($lotes->pluck('producto_id')->all()))));
                $nombres = [];
                $deRetirados = [];
                $retirados = null;
                foreach ($lotes as $lote) {
                    if ($lote->version !== $vistos[$lote->id]) {
                        throw BajaRechazada::cambio($lote->numero_lote);
                    }
                    if ($lote->cantidad_actual <= 0) {
                        throw BajaRechazada::sinUnidades($lote->numero_lote);
                    }
                    // Un lote vencido del inventario inicial (HU-05.7) entra hoy: no pudo entregarse antes.
                    if ($entregadoEl < $lote->fecha_ingreso->format('Y-m-d')) {
                        throw BajaRechazada::dato('entregado_el', "El lote {$lote->numero_lote} entró al inventario el {$lote->fecha_ingreso->format('d/m/Y')}: no pudo entregarse al gestor antes. Revise el día de la entrega.");
                    }
                    if (! in_array($lote->estado, [EstadoLote::Disponible, EstadoLote::Vencido], true)) {
                        throw BajaRechazada::dato('lotes', "El lote {$lote->numero_lote} está {$lote->estado->etiqueta()}: no se da de baja por vencimiento.");
                    }
                    $producto = $this->catalogo->producto($lote->producto_id);
                    $retirado = $producto === null ? ($retirados ??= $this->catalogo->retirados())[$lote->producto_id] ?? null : null;
                    if ($producto === null && $retirado === null) {
                        throw BajaRechazada::dato('lotes', "El producto del lote {$lote->numero_lote} no está en el catálogo. Vuelva a abrir la lista.");
                    }
                    // Un producto retirado del catálogo ya no se vende, sea cual sea la fecha de su lote (HU-04.9):
                    // no se le exige la regla de vida útil, pero sí que se haya entregado después de recibirlo y de retirarlo.
                    if ($retirado !== null) {
                        $desde = max($lote->fecha_ingreso->format('Y-m-d'), Lote::dia($retirado->retiradoEl));
                        if ($entregadoEl < $desde) {
                            throw BajaRechazada::dato('entregado_el', "El lote {$lote->numero_lote} todavía no se había recibido o el producto no se había retirado el ".(new DateTimeImmutable($entregadoEl))->format('d/m/Y').'. Revise el día de la entrega.');
                        }
                    }
                    if ($producto !== null) {
                        $esMedicamento = ! isset($noFarmaceuticos[$lote->producto_id]);
                        if ($this->vendibles->alcanza($esMedicamento, $lote->fecha_vencimiento, $hoy)) {
                            throw BajaRechazada::todaviaSeVende($lote->numero_lote);
                        }
                        $ultimoDia = $this->vendibles->ultimoDiaDeVenta($esMedicamento, $lote->fecha_vencimiento);
                        if ($entregadoEl <= $ultimoDia) {
                            throw BajaRechazada::dato('entregado_el', "El lote {$lote->numero_lote} se vendía hasta el ".(new DateTimeImmutable($ultimoDia))->format('d/m/Y').': no pudo entregarse al gestor ese día. Revise el día de la entrega.');
                        }
                    }
                    if ($producto?->condicionVenta->esControlEspecial() ?? $retirado->esControlEspecial) {
                        throw BajaRechazada::dato('lotes', "El lote {$lote->numero_lote} es de control especial: su destrucción tiene un trámite propio (M16).");
                    }
                    $nombres[$lote->id] = $producto?->nombre ?? "{$retirado->nombre} (retirado del catálogo)";
                    $deRetirados[$lote->id] = $retirado !== null;
                }

                $acta = (new ActaBaja)->forceFill([
                    'gestor' => $gestor,
                    'certificado_gestor' => $certificado,
                    'entregado_el' => $entregadoEl,
                    'firmado_por' => $userId,
                    'registro_firmante' => $registro->numeroRegistro,
                    'clave_idempotencia' => $clave,
                ]);
                $acta->save();

                $unidades = 0;
                foreach ($lotes as $lote) {
                    $cantidad = $lote->cantidad_actual;
                    $unidades += $cantidad;

                    (new ActaBajaItem)->forceFill([
                        'acta_baja_id' => $acta->id,
                        'producto_id' => $lote->producto_id,
                        'lote_id' => $lote->id,
                        'producto_nombre' => mb_substr($nombres[$lote->id], 0, 255),
                        'numero_lote' => $lote->numero_lote,
                        'fecha_vencimiento' => $lote->fecha_vencimiento->format('Y-m-d'),
                        'cantidad' => $cantidad,
                        'costo_unitario' => $lote->costo_unitario,
                    ])->save();

                    $lote->cantidad_actual = 0;
                    $lote->estado = EstadoLote::Vencido;
                    $lote->version++;
                    $lote->save();

                    (new MovimientoInventario)->forceFill([
                        'producto_id' => $lote->producto_id,
                        'lote_id' => $lote->id,
                        'tipo' => TipoMovimiento::BajaVencimiento,
                        'cantidad' => $cantidad,
                        'saldo_anterior' => $cantidad,
                        'saldo_nuevo' => 0,
                        'motivo' => $deRetirados[$lote->id] ? "Baja de un producto retirado del catálogo, acta {$acta->id}" : "Baja por vencimiento, acta {$acta->id}",
                        'documento_tipo' => self::DOCUMENTO,
                        'documento_id' => (string) $acta->id,
                        'user_id' => $userId,
                    ])->save();
                }

                $this->bitacora->registrar('acta_baja.registrada', $userId, 'acta_baja', $acta->id, [], [
                    'lotes' => $loteIds,
                    'unidades' => $unidades,
                    'certificado_gestor' => $certificado,
                    'entregado_el' => $entregadoEl,
                ]);

                return $acta;
            }, self::INTENTOS_ANTE_DEADLOCK);
        } catch (BajaRechazada|UniqueConstraintViolationException $error) {
            // Un reenvío de una baja ya hecha (antes o a la vez) encuentra los lotes cambiados o
            // choca con la clave. Fuera de la transacción, esta lectura ve lo confirmado: si está
            // el acta, es esa. Por eso no hace falta buscar la clave antes.
            $yaHecha = $this->conLaClave($clave) ?? throw $error;

            return $this->mismaBaja($yaHecha, $pedido);
        }
    }

    private function conLaClave(string $clave): ?ActaBaja
    {
        return ActaBaja::query()->where('clave_idempotencia', $clave)->first();
    }

    /**
     * Lo ya hecho con esa clave tiene que ser esta misma baja: los mismos
     * lotes, el mismo gestor, certificado y día. Si no, quien la reenvía cree
     * que guardó algo que no se guardó.
     *
     * @param  array{0: list<int>, 1: string, 2: string, 3: string}  $pedido
     */
    private function mismaBaja(ActaBaja $acta, array $pedido): ActaBaja
    {
        $hecho = [
            $acta->items()->orderBy('lote_id')->pluck('lote_id')->map(fn ($id): int => (int) $id)->all(),
            $acta->gestor,
            $acta->certificado_gestor,
            $acta->entregado_el->format('Y-m-d'),
        ];
        if ($hecho !== $pedido) {
            throw BajaRechazada::dato('lotes', 'Este formulario ya registró otra baja. Vuelva a abrir la lista.');
        }

        return $acta;
    }
}
