<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\CodigoRechazado;
use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\EstadoDeCodigo;
use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use App\Modules\Catalogo\Contracts\RegistroDelProducto;
use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Data\LineaRecibida;
use App\Modules\Inventario\Data\RecepcionDeMercancia;
use App\Modules\Inventario\Data\VencimientoImpreso;
use App\Modules\Inventario\Enums\ResultadoRecepcion;
use App\Modules\Inventario\Exceptions\EntradaRechazada;
use App\Modules\Inventario\Exceptions\RecepcionRechazada;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Inventario\Models\Recepcion;
use App\Modules\Inventario\Models\RecepcionItem;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * La recepción técnica de una llegada de mercancía (HU-04.3, RF04-03, Res.
 * 1403 de 2007; ADR-15). Deja el acta, y por cada lote aceptado su entrada al
 * inventario. Todo o nada.
 *
 * Dos clases de «no»:
 * - Un dato que falta o está mal, o un producto que no se recibe por aquí:
 *   no se guarda nada y se dice qué corregir. Eso incluye un medicamento por
 *   clasificar (el regente lo clasifica primero, para saber si exige nevera)
 *   y uno de control especial (se recibe por su libro oficial, Res. 1478 de
 *   2006, hasta que exista M16): decisiones del propietario.
 * - Un lote que la revisión técnica no deja entrar: queda en el acta como
 *   rechazado, con su motivo, y no entra al inventario. Los motivos: empaque
 *   averiado, temperatura de llegada fuera de 2 a 8 °C en un producto de
 *   cadena de frío, registro INVIMA no vigente, o menos vida útil de la que
 *   exige el motor (R12, el mismo predicado que la venta). Los demás lotes de
 *   la misma factura sí entran.
 *
 * Solo de un proveedor autorizado ese día (HU-04.3a), y solo lo registra quien
 * tiene `inventario.registrar_entrada`: personal activo de la droguería
 * (vendedor, regente o administrador), por Firmante (doc 07 #13).
 *
 * Los lotes aceptados entran por RegistrarEntrada, y solo esta acción la
 * llama (lo verifica una prueba de arquitectura): un solo camino crea lotes.
 */
final class RegistrarRecepcion
{
    /** La cadena de frío: de 2 a 8 °C, los dos extremos incluidos. */
    public const FRIO_MINIMO = 2.0;

    public const FRIO_MAXIMO = 8.0;

    public const MAX_LINEAS = 100;

    /** Un vencimiento más lejano casi seguro es un año mal escrito (2072 por 2027). */
    public const MAX_ANIOS_DE_VIDA = 10;

    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly LotesVendibles $vendibles,
        private readonly RegistrarEntrada $registrarEntrada,
        private readonly CodigosDeBarras $codigos,
        private readonly Firmante $firmante,
    ) {}

    public function handle(RecepcionDeMercancia $recepcion): Recepcion
    {
        $this->firmante->exigir($recepcion->recibidoPor, 'Solo el personal de la droguería que recibe mercancía puede registrar una recepción.', 'inventario.registrar_entrada');

        // El día de la droguería, aunque quien llama (un job, la consola) mande otra zona.
        $hoy = $recepcion->hoy->setTimezone(new DateTimeZone((string) config('app.timezone')));
        $clave = $recepcion->claveIdempotencia ?? (string) Str::uuid();

        if (($yaRegistrada = $this->yaRegistrada($clave)) !== null) {
            return $yaRegistrada;
        }

        $factura = trim($recepcion->numeroFactura);
        if ($factura === '' || mb_strlen($factura) > 50) {
            throw RecepcionRechazada::cabecera('numeroFactura', 'Escriba el número de la factura del proveedor (hasta 50 caracteres).');
        }

        if ($recepcion->proveedorId === null || ! Proveedor::query()->autorizadosEn($hoy)->whereKey($recepcion->proveedorId)->exists()) {
            throw RecepcionRechazada::cabecera('proveedorId', 'Elija un proveedor autorizado: solo se recibe de proveedores que el regente verificó.');
        }

        $anterior = Recepcion::query()->where('proveedor_id', $recepcion->proveedorId)->where('numero_factura', $factura)->latest('recibida_at')->first();
        if ($anterior !== null && ! $recepcion->esOtraEntregaDeLaFactura) {
            throw RecepcionRechazada::cabecera('facturaRepetida', "Esta factura de este proveedor ya se recibió el {$anterior->recibida_at->format('d/m/Y')} (acta #{$anterior->id}). Si es otra entrega de la misma factura, confírmelo; si no, no la registre otra vez.");
        }

        $observaciones = trim((string) $recepcion->observaciones);
        if (mb_strlen($observaciones) > 500) {
            throw RecepcionRechazada::cabecera('observaciones', 'Las observaciones pueden tener hasta 500 caracteres.');
        }

        if ($recepcion->lineas === [] || count($recepcion->lineas) > self::MAX_LINEAS) {
            throw RecepcionRechazada::cabecera('lineas', 'Agregue al menos un lote (hasta '.self::MAX_LINEAS.' por recepción).');
        }

        $revisadas = [];
        $vistos = [];
        foreach (array_values($recepcion->lineas) as $i => $linea) {
            $revisada = $this->revisar($linea, $i, $hoy);
            $llave = $revisada['producto']->id.'|'.$revisada['numero_lote'];
            if (isset($vistos[$llave])) {
                throw RecepcionRechazada::linea($i, 'numeroLote', 'Este lote del mismo producto ya está en el lote '.($vistos[$llave] + 1).' de esta recepción: sume las unidades allí.');
            }
            $vistos[$llave] = $i;
            $revisadas[] = $revisada;
        }

        try {
            return DB::transaction(fn (): Recepcion => $this->guardar($recepcion, $hoy, $clave, $factura, $observaciones, $revisadas));
        } catch (UniqueConstraintViolationException $error) {
            // La misma recepción entró por otro lado en ese instante.
            return $this->yaRegistrada($clave) ?? throw $error;
        } catch (EntradaRechazada $rechazo) {
            // Algo cambió entre la revisión y la entrada (por ejemplo, el regente
            // revocó al proveedor): no quedó nada, y se dice qué.
            throw RecepcionRechazada::cabecera('proveedorId', $rechazo->getMessage());
        } catch (CodigoRechazado $rechazo) {
            // Otro asoció ese código a otro producto entre la revisión y el registro.
            throw RecepcionRechazada::cabecera('lineas', $rechazo->getMessage());
        }
    }

    private function yaRegistrada(string $clave): ?Recepcion
    {
        return Recepcion::query()->with('items')->where('clave_idempotencia', $clave)->first();
    }

    /** @param list<array<string, mixed>> $revisadas */
    private function guardar(RecepcionDeMercancia $recepcion, DateTimeImmutable $hoy, string $clave, string $factura, string $observaciones, array $revisadas): Recepcion
    {
        $acta = (new Recepcion)->forceFill([
            'proveedor_id' => $recepcion->proveedorId,
            'numero_factura' => $factura,
            'recibido_por' => $recepcion->recibidoPor,
            'recibida_at' => $hoy,
            'observaciones' => $observaciones === '' ? null : $observaciones,
            'clave_idempotencia' => $clave,
        ]);
        $acta->save();

        foreach ($revisadas as $r) {
            /** @var ProductoCatalogo $producto */
            $producto = $r['producto'];
            /** @var RegistroDelProducto $registro */
            $registro = $r['registro'];

            $loteId = null;
            if ($r['motivos'] === []) {
                $loteId = $this->registrarEntrada->handle(new EntradaDeLote(
                    productoId: $producto->id,
                    proveedorId: (int) $recepcion->proveedorId,
                    numeroLote: $r['numero_lote'],
                    fechaVencimiento: $r['vencimiento']->fecha,
                    cantidad: $r['cantidad'],
                    costoUnitario: $r['costo'],
                    numeroFactura: $factura,
                    recibidoPor: $recepcion->recibidoPor,
                    hoy: $hoy,
                ))->id;
            }

            (new RecepcionItem)->forceFill([
                'recepcion_id' => $acta->id,
                'producto_id' => $producto->id,
                'producto_nombre' => mb_substr($producto->nombre, 0, 255),
                'numero_lote' => $r['numero_lote'],
                'fecha_vencimiento' => $r['vencimiento']->fecha->format('Y-m-d'),
                'vencimiento_solo_mes' => $r['vencimiento']->soloMes,
                'cantidad' => $r['cantidad'],
                'costo_unitario' => $r['costo'],
                'empaque_bueno' => $r['empaque_bueno'],
                'temperatura_llegada' => $r['temperatura'],
                'requeria_frio' => $producto->requiereCadenaFrio,
                'registro_sanitario' => $registro->numero === null ? null : mb_substr($registro->numero, 0, 50),
                'registro_estado' => $registro->estado === null ? null : mb_substr($registro->estado, 0, 50),
                'registro_vence' => $registro->vence,
                'registro_vigente' => $registro->vigente,
                'resultado' => $loteId === null ? ResultadoRecepcion::Rechazado : ResultadoRecepcion::Aceptado,
                'motivo_rechazo' => $r['motivos'] === [] ? null : implode('; ', $r['motivos']),
                'lote_id' => $loteId,
            ])->save();

            // El código nuevo de la caja se asocia aquí, al registrar, y no al
            // tocar el producto en la pantalla: un toque equivocado no deja
            // nada asociado (HU-03.4). También si el lote se rechazó: la caja
            // sigue siendo de ese producto.
            if ($r['codigo'] !== null) {
                $this->codigos->asociar($r['codigo'], $producto->id, $recepcion->recibidoPor);
            }
        }

        return $acta->load('items');
    }

    /**
     * Valida los datos de un lote (si algo está mal, no se guarda nada) y
     * hace la revisión técnica (los motivos de rechazo que van al acta).
     *
     * @return array<string, mixed>
     */
    private function revisar(LineaRecibida $linea, int $i, DateTimeImmutable $hoy): array
    {
        $producto = $linea->productoId === null ? null : $this->catalogo->producto($linea->productoId);
        $registro = $producto === null ? null : $this->catalogo->registroSanitario($producto->id, $hoy);
        if ($producto === null || $registro === null) {
            throw RecepcionRechazada::linea($i, 'productoId', 'Elija el producto de la lista.');
        }
        if ($producto->esMedicamento && ! $producto->clasificado) {
            throw RecepcionRechazada::linea($i, 'productoId', 'Este medicamento está por clasificar: pídale al regente que lo clasifique primero, para saber si necesita nevera.');
        }

        // El código leído de la caja: o es nuevo, o ya es de este mismo producto.
        $codigo = trim((string) $linea->codigoDeBarras);
        if ($codigo !== '') {
            $delCodigo = $this->codigos->buscar($codigo);
            if ($delCodigo->estado === EstadoDeCodigo::Invalido || $delCodigo->estado === EstadoDeCodigo::NoDisponible) {
                throw RecepcionRechazada::linea($i, 'codigoDeBarras', (string) $delCodigo->descripcion);
            }
            if ($delCodigo->estado === EstadoDeCodigo::Producto && $delCodigo->producto?->id !== $producto->id) {
                throw RecepcionRechazada::linea($i, 'codigoDeBarras', "El código {$delCodigo->codigo} ya es de «{$delCodigo->producto?->nombre}», no de este producto. Corrija el producto o no asocie el código.");
            }
        }
        if ($producto->condicionVenta->esControlEspecial()) {
            throw RecepcionRechazada::linea($i, 'productoId', 'Es de control especial: se recibe con el libro oficial, todavía no por el sistema.');
        }

        $numeroLote = mb_strtoupper(trim($linea->numeroLote));
        if ($numeroLote === '' || mb_strlen($numeroLote) > 50) {
            throw RecepcionRechazada::linea($i, 'numeroLote', 'Escriba el número de lote como viene en la caja.');
        }

        try {
            $vencimiento = VencimientoImpreso::desde($linea->vencimiento);
        } catch (InvalidArgumentException $error) {
            throw RecepcionRechazada::linea($i, 'vencimiento', $error->getMessage());
        }
        if ($vencimiento->fecha > $hoy->modify('+'.self::MAX_ANIOS_DE_VIDA.' years')) {
            throw RecepcionRechazada::linea($i, 'vencimiento', 'Vencería en más de '.self::MAX_ANIOS_DE_VIDA.' años: revise que el año esté bien escrito.');
        }

        $cantidad = trim($linea->cantidad);
        if (! ctype_digit($cantidad) || (int) $cantidad < 1 || (int) $cantidad > 100_000) {
            throw RecepcionRechazada::linea($i, 'cantidad', 'Escriba cuántas unidades llegaron, en número entero.');
        }

        $costo = trim($linea->costoUnitario);
        if (preg_match('/^\d+,\d{1,2}$/', $costo) === 1) {
            $costo = str_replace(',', '.', $costo);
        }
        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $costo) !== 1) {
            throw RecepcionRechazada::linea($i, 'costoUnitario', 'Escriba el costo por unidad en pesos, sin puntos de miles (por ejemplo, 1850 o 1850,50).');
        }

        if ($linea->empaqueBueno === null) {
            throw RecepcionRechazada::linea($i, 'empaqueBueno', 'Revise el empaque y marque cómo llegó.');
        }

        // La temperatura solo se pide y se guarda en un producto de cadena de
        // frío: en otro, un número que quedó escrito no lo midió nadie.
        $temperatura = null;
        if ($producto->requiereCadenaFrio) {
            $textoTemperatura = str_replace(',', '.', trim((string) $linea->temperatura));
            if ($textoTemperatura === '') {
                throw RecepcionRechazada::linea($i, 'temperatura', 'Este producto es de cadena de frío: mida y escriba la temperatura con la que llegó.');
            }
            if (preg_match('/^-?\d{1,2}(\.\d)?$/', $textoTemperatura) !== 1) {
                throw RecepcionRechazada::linea($i, 'temperatura', 'Escriba la temperatura en grados, con un decimal como mucho (por ejemplo, 4,5).');
            }
            $temperatura = number_format((float) $textoTemperatura, 1, '.', '');
        }

        // La revisión técnica: lo que no deja entrar el lote.
        $motivos = [];
        if (! $linea->empaqueBueno) {
            $motivos[] = 'Empaque averiado';
        }
        if ($temperatura !== null && ((float) $temperatura < self::FRIO_MINIMO || (float) $temperatura > self::FRIO_MAXIMO)) {
            $leida = str_ends_with($temperatura, '.0') ? substr($temperatura, 0, -2) : $temperatura;
            $motivos[] = 'Llegó a '.str_replace('.', ',', $leida).' °C: la cadena de frío exige entre 2 y 8 °C';
        }
        if (! $registro->vigente) {
            $motivos[] = 'Registro INVIMA no vigente';
        }
        if (! $this->vendibles->alcanza($producto->esMedicamento, $vencimiento->fecha, $hoy)) {
            $minimo = new DateTimeImmutable($this->vendibles->vencimientoMinimo($producto->esMedicamento, $hoy));
            $motivos[] = 'Vence el '.$vencimiento->fecha->format('d/m/Y').': no alcanza la vida útil mínima (se recibe lo que vence el '.$minimo->format('d/m/Y').' o después)';
        }

        return [
            'producto' => $producto,
            'registro' => $registro,
            'numero_lote' => $numeroLote,
            'vencimiento' => $vencimiento,
            'cantidad' => (int) $cantidad,
            'costo' => $costo,
            'empaque_bueno' => $linea->empaqueBueno,
            'temperatura' => $temperatura,
            'codigo' => $codigo === '' ? null : $codigo,
            'motivos' => $motivos,
        ];
    }
}
