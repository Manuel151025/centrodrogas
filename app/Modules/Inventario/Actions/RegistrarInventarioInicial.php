<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use App\Modules\Catalogo\Contracts\RegistroDelProducto;
use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Data\InventarioDeEstantes;
use App\Modules\Inventario\Data\LineaDeInventarioInicial;
use App\Modules\Inventario\Data\ReglasDeEntrada;
use App\Modules\Inventario\Data\VencimientoImpreso;
use App\Modules\Inventario\Exceptions\EntradaRechazada;
use App\Modules\Inventario\Exceptions\InventarioInicialRechazado;
use App\Modules\Inventario\Models\CierreInventarioInicial;
use App\Modules\Inventario\Models\InventarioInicial;
use App\Modules\Inventario\Models\InventarioInicialItem;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * El inventario inicial (HU-05.7, ADR-16): lo que ya está en los estantes el
 * día que arranca el sistema, lote por lote, con un acta que firma el regente.
 * Todo o nada.
 *
 * - **Mientras el inventario inicial está abierto**, tantas actas como haga
 *   falta: un lote olvidado, otra bodega, un vencimiento mal escrito (se deja
 *   en cero con un ajuste y se registra bien). El regente lo cierra cuando
 *   terminó de contar (CerrarInventarioInicial); después, todo va por la
 *   recepción y el ajuste. *Desviación del criterio 5, que pedía uno solo por
 *   producto: no dejaba corregir nada, y no se cerraba nunca.*
 * - **La firma el regente** (`inventario.inventario_inicial`, exclusivo:
 *   exige registro sanitario vigente). El acta guarda el número de ese
 *   registro, como la de baja, y queda en la bitácora.
 * - **Un dato que falta o está mal**, o un producto que no tiene lotes por el
 *   sistema (ReglasDeEntrada, las mismas de la recepción), no guarda nada y
 *   dice qué corregir.
 * - **Un lote no apto queda en el acta, no desaparece** (criterio 2):
 *   - vencido o sin la vida útil que exige el motor (R12, el mismo predicado
 *     que la venta y la recepción): entra al inventario para la baja
 *     (HU-04.7) y no se vende, porque eso lo decide la fecha;
 *   - con el registro INVIMA no vigente: no entra (no hay cómo venderlo ni
 *     darlo de baja por aquí), y el acta lo dice.
 * - Cada lote entra por RegistrarEntrada (`inventario_inicial`, sin
 *   proveedor; el documento es el acta): un solo camino crea lotes.
 * - La misma clave del formulario devuelve el acta de la primera vez.
 */
final class RegistrarInventarioInicial
{
    public const MAX_LINEAS = 100;

    /** Un lote vencido hace más casi seguro es un año mal escrito (2017 por 2027). */
    public const MAX_ANIOS_VENCIDO = 5;

    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly LotesVendibles $vendibles,
        private readonly RegistrarEntrada $registrarEntrada,
        private readonly ConsultaPersonalSanitario $personal,
        private readonly Firmante $firmante,
        private readonly Bitacora $bitacora,
    ) {}

    public function handle(InventarioDeEstantes $inventario): InventarioInicial
    {
        $this->firmante->exigir($inventario->registradoPor, 'Solo el regente, con su registro sanitario vigente, registra y firma el inventario inicial.', 'inventario.inventario_inicial');

        // El día de la droguería, aunque quien llama mande otra zona.
        $hoy = $inventario->hoy->setTimezone(new DateTimeZone((string) config('app.timezone')));
        $clave = trim((string) ($inventario->claveIdempotencia ?? Str::uuid()));
        if ($clave === '' || mb_strlen($clave) > 36) {
            throw InventarioInicialRechazado::cabecera('lineas', 'Falta la clave del formulario: vuelva a abrir la pantalla.');
        }
        if (($yaRegistrado = $this->yaRegistrado($clave)) !== null) {
            return $yaRegistrado;
        }

        $cierre = CierreInventarioInicial::query()->first();
        if ($cierre !== null) {
            throw InventarioInicialRechazado::cabecera('lineas', 'El inventario inicial se cerró el '.$cierre->cerrado_at->format('d/m/Y').': lo que llega entra por la recepción, y las diferencias se corrigen con un ajuste.');
        }

        $observaciones = trim((string) $inventario->observaciones);
        if (mb_strlen($observaciones) > 500) {
            throw InventarioInicialRechazado::cabecera('observaciones', 'Las observaciones pueden tener hasta 500 caracteres.');
        }
        // El acta es inmutable y la ve todo el que ve el inventario: ni cédulas, ni teléfonos, ni correos (como el ajuste).
        if (preg_match('/\d{7,}|@/', (string) preg_replace('/[\s.]/u', '', $observaciones)) === 1) {
            throw InventarioInicialRechazado::cabecera('observaciones', 'Las observaciones no pueden llevar números de documento, teléfonos ni correos: el acta no se borra.');
        }
        if ($inventario->lineas === [] || count($inventario->lineas) > self::MAX_LINEAS) {
            throw InventarioInicialRechazado::cabecera('lineas', 'Agregue al menos un lote (hasta '.self::MAX_LINEAS.' por acta).');
        }

        $revisadas = [];
        $vistos = [];
        foreach (array_values($inventario->lineas) as $i => $linea) {
            $revisada = $this->revisar($linea, $i, $hoy);
            $llave = $revisada['producto']->id.'|'.$revisada['numero_lote'];
            if (isset($vistos[$llave])) {
                throw InventarioInicialRechazado::linea($i, 'numeroLote', 'Este lote del mismo producto ya está en el lote '.($vistos[$llave] + 1).' del acta: sume las unidades allí.');
            }
            $vistos[$llave] = $i;
            $revisadas[] = $revisada;
        }

        $registro = $this->personal->registroVigente($inventario->registradoPor, $hoy)
            ?? throw InventarioInicialRechazado::cabecera('lineas', 'Su registro sanitario no está vigente hoy: no puede firmar el acta.');

        try {
            return DB::transaction(fn (): InventarioInicial => $this->guardar($inventario, $hoy, $clave, $observaciones, $registro->numeroRegistro, $revisadas), 3);
        } catch (UniqueConstraintViolationException $error) {
            // El mismo formulario entró por otro lado en ese instante.
            return $this->yaRegistrado($clave) ?? throw $error;
        } catch (EntradaRechazada $rechazo) {
            // Algo cambió entre la revisión y la entrada (el producto se retiró o se reclasificó): no quedó nada.
            throw InventarioInicialRechazado::cabecera('lineas', $rechazo->getMessage());
        }
    }

    private function yaRegistrado(string $clave): ?InventarioInicial
    {
        return InventarioInicial::query()->with('items')->where('clave_idempotencia', $clave)->first();
    }

    /** @param list<array<string, mixed>> $revisadas */
    private function guardar(InventarioDeEstantes $inventario, DateTimeImmutable $hoy, string $clave, string $observaciones, string $registroFirmante, array $revisadas): InventarioInicial
    {
        // Dentro de la transacción se vuelve a mirar: otra pestaña lo pudo cerrar mientras tanto.
        if (CierreInventarioInicial::query()->lockForUpdate()->first() !== null) {
            throw InventarioInicialRechazado::cabecera('lineas', 'El inventario inicial se acaba de cerrar: lo que llega entra por la recepción.');
        }

        $acta = (new InventarioInicial)->forceFill([
            'registrado_por' => $inventario->registradoPor,
            'registro_firmante' => mb_substr($registroFirmante, 0, 50),
            'registrado_at' => $hoy,
            'observaciones' => $observaciones === '' ? null : $observaciones,
            'clave_idempotencia' => $clave,
        ]);
        $acta->save();

        $noAptos = 0;
        foreach ($revisadas as $r) {
            /** @var ProductoCatalogo $producto */
            $producto = $r['producto'];
            /** @var RegistroDelProducto $registro */
            $registro = $r['registro'];

            $loteId = null;
            if ($r['entra']) {
                $loteId = $this->registrarEntrada->handle(new EntradaDeLote(
                    productoId: $producto->id,
                    proveedorId: null,
                    numeroLote: $r['numero_lote'],
                    fechaVencimiento: $r['vencimiento']->fecha,
                    cantidad: $r['cantidad'],
                    costoUnitario: $r['costo'],
                    documento: (string) $acta->id,
                    recibidoPor: $inventario->registradoPor,
                    hoy: $hoy,
                    tipo: TipoMovimiento::InventarioInicial,
                ))->id;
            }
            $noAptos += $r['motivo'] === null ? 0 : 1;

            (new InventarioInicialItem)->forceFill([
                'inventario_inicial_id' => $acta->id,
                'producto_id' => $producto->id,
                'producto_nombre' => mb_substr($producto->nombre, 0, 255),
                'numero_lote' => $r['numero_lote'],
                'fecha_vencimiento' => $r['vencimiento']->fecha->format('Y-m-d'),
                'vencimiento_solo_mes' => $r['vencimiento']->soloMes,
                'cantidad' => $r['cantidad'],
                'costo_unitario' => $r['costo'],
                'registro_sanitario' => $registro->numero === null ? null : mb_substr($registro->numero, 0, 50),
                'registro_estado' => $registro->estado === null ? null : mb_substr($registro->estado, 0, 50),
                'registro_vence' => $registro->vence,
                'registro_vigente' => $registro->vigente,
                'requeria_frio' => $producto->requiereCadenaFrio,
                'resultado' => $r['motivo'] === null ? InventarioInicialItem::APTO : InventarioInicialItem::NO_APTO,
                'motivo' => $r['motivo'],
                'lote_id' => $loteId,
            ])->save();
        }

        $this->bitacora->registrar('inventario_inicial.registrado', $inventario->registradoPor, 'inventario_inicial', $acta->id, despues: [
            'lotes' => count($revisadas),
            'no_aptos' => $noAptos,
            'registro_firmante' => $acta->registro_firmante,
        ]);

        return $acta->load('items');
    }

    /**
     * Valida los datos de un lote (si algo está mal, no se guarda nada) y
     * decide si es apto: si no, el motivo va al acta, y `entra` dice si el
     * lote entra al inventario para la baja.
     *
     * @return array<string, mixed>
     */
    private function revisar(LineaDeInventarioInicial $linea, int $i, DateTimeImmutable $hoy): array
    {
        $producto = $linea->productoId === null ? null : $this->catalogo->producto($linea->productoId);
        $registro = $producto === null ? null : $this->catalogo->registroSanitario($producto->id, $hoy);
        if ($producto === null || $registro === null) {
            throw InventarioInicialRechazado::linea($i, 'productoId', 'Elija el producto de la lista.');
        }
        if (($porQueNo = ReglasDeEntrada::porQueNo($producto)) !== null) {
            throw InventarioInicialRechazado::linea($i, 'productoId', $porQueNo);
        }

        $numeroLote = ReglasDeEntrada::numeroLote($linea->numeroLote);
        if ($numeroLote === '' || mb_strlen($numeroLote) > 50) {
            throw InventarioInicialRechazado::linea($i, 'numeroLote', 'Escriba el número de lote como viene en la caja.');
        }

        try {
            $vencimiento = VencimientoImpreso::desde($linea->vencimiento);
        } catch (InvalidArgumentException $error) {
            throw InventarioInicialRechazado::linea($i, 'vencimiento', $error->getMessage());
        }
        if ($vencimiento->fecha > $hoy->modify('+'.ReglasDeEntrada::MAX_ANIOS_DE_VIDA.' years')) {
            throw InventarioInicialRechazado::linea($i, 'vencimiento', 'Vencería en más de '.ReglasDeEntrada::MAX_ANIOS_DE_VIDA.' años: revise que el año esté bien escrito.');
        }
        if ($vencimiento->fecha < $hoy->modify('-'.self::MAX_ANIOS_VENCIDO.' years')) {
            throw InventarioInicialRechazado::linea($i, 'vencimiento', 'Venció hace más de '.self::MAX_ANIOS_VENCIDO.' años: revise que el año esté bien escrito.');
        }

        $cantidad = trim($linea->cantidad);
        if (! ctype_digit($cantidad) || (int) $cantidad < 1 || (int) $cantidad > 100_000) {
            throw InventarioInicialRechazado::linea($i, 'cantidad', 'Escriba cuántas unidades hay, en número entero.');
        }

        try {
            $costo = ReglasDeEntrada::costo($linea->costoUnitario);
        } catch (InvalidArgumentException $error) {
            throw InventarioInicialRechazado::linea($i, 'costoUnitario', $error->getMessage().' Si no lo sabe, déjelo vacío.');
        }

        // Si no es apto, por qué, y si entra al inventario para la baja.
        $motivo = null;
        $entra = true;
        if (! $registro->vigente) {
            $motivo = 'Registro INVIMA no vigente: no entra al inventario. Sepárelo para devolverlo o darlo de baja.';
            $entra = false;
        } elseif ($vencimiento->fecha < $hoy->setTime(0, 0)) {
            $motivo = 'Venció el '.$vencimiento->fecha->format('d/m/Y').': queda fuera de la venta, para la baja.';
        } elseif (! $this->vendibles->alcanza($producto->esMedicamento, $vencimiento->fecha, $hoy)) {
            $minimo = new DateTimeImmutable($this->vendibles->vencimientoMinimo($producto->esMedicamento, $hoy));
            $motivo = 'Vence el '.$vencimiento->fecha->format('d/m/Y').': no alcanza la vida útil para venderse (se vende lo que vence el '.$minimo->format('d/m/Y').' o después). Queda fuera de la venta, para la baja.';
        }

        return [
            'producto' => $producto,
            'registro' => $registro,
            'numero_lote' => $numeroLote,
            'vencimiento' => $vencimiento,
            'cantidad' => (int) $cantidad,
            'costo' => $costo,
            'motivo' => $motivo,
            'entra' => $entra,
        ];
    }
}
