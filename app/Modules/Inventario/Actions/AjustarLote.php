<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\AjusteRechazado;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Corrige la cantidad de un lote cuando el conteo físico no coincide
 * (HU-04.6, RF04-06).
 *
 * - Es una diferencia (+3, −2), no una cantidad fija: se aplica sobre el lote
 *   bloqueado (`lockForUpdate`), así que una venta del mostrador mientras
 *   alguien cuenta se aplica también y no se pierde (criterio 4). La pantalla
 *   calcula la diferencia entre lo contado y lo que mostraba al abrir el
 *   ajuste; quien ajusta cuenta después de abrirlo.
 * - Dos conteos del mismo lote a la vez no restan dos veces el mismo
 *   faltante: `ultimoAjusteVisto` es el último ajuste del lote que había al
 *   abrir (0 si ninguno); si otro entró después, se rechaza y se pide volver
 *   a contar. Las ventas no lo rechazan. Sin él (null: una llamada que no
 *   viene de la pantalla) no se revisa.
 * - `clave` es el número del documento: el mismo ajuste reenviado se aplica
 *   una vez, y la misma clave con otro lote u otra diferencia se rechaza.
 *   Se revisa antes que el saldo: un reenvío no da un error falso.
 * - Nunca deja el lote en negativo (y la base tampoco lo admite: CHECK). En 0
 *   queda agotado; un agotado que recibe unidades vuelve a disponible; un lote
 *   bloqueado o vencido conserva su estado.
 * - Deja un movimiento inmutable con el motivo, quién y los saldos, y una fila
 *   en la bitácora (HU-00), sin el motivo, que es texto libre.
 * - Quién: `inventario.ajustar` (regente y administrador). Si el producto es
 *   de control especial, está por clasificar (puede serlo) o el catálogo ya no
 *   lo reconoce: solo el regente (`inventario.ajustar_control_especial`, que
 *   exige registro vigente). En la duda, la regla más estricta.
 */
final class AjustarLote
{
    public const DOCUMENTO = 'ajuste_inventario';

    private const INTENTOS_ANTE_DEADLOCK = 3;

    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $loteId, int $diferencia, string $motivo, string $clave, int $userId, ?int $ultimoAjusteVisto = null): MovimientoInventario
    {
        $this->firmante->exigir($userId, 'Solo el regente o el administrador ajustan el inventario.', 'inventario.ajustar');

        if ($diferencia === 0) {
            throw AjusteRechazado::dato('cantidad', 'Lo contado es igual a lo que dice el sistema: no hay nada que ajustar.');
        }
        if (abs($diferencia) > 100_000) {
            throw AjusteRechazado::dato('cantidad', 'Esa diferencia es demasiado grande: revise lo contado.');
        }

        $motivo = trim((string) preg_replace('/\s+/u', ' ', $motivo));
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255) {
            throw AjusteRechazado::dato('motivo', 'Escriba por qué se ajusta (por ejemplo, «conteo físico del 18 de noviembre»), entre 5 y 255 caracteres.');
        }
        // El movimiento es inmutable y lo ve todo el que ve el inventario: ni cédulas, ni teléfonos, ni correos.
        // Los puntos y espacios se quitan («1.117.234.567», «313 452 6797»); los guiones no (una fecha «18-11-2026»).
        if (preg_match('/\d{7,}|@/', (string) preg_replace('/[\s.]/u', '', $motivo)) === 1) {
            throw AjusteRechazado::dato('motivo', 'El motivo no puede llevar números de documento, teléfonos ni correos: el movimiento no se borra.');
        }

        $clave = trim($clave);
        if ($clave === '' || mb_strlen($clave) > 50) {
            throw AjusteRechazado::dato('cantidad', 'Falta la clave del ajuste: vuelva a abrir la pantalla.');
        }

        try {
            return DB::transaction(function () use ($loteId, $diferencia, $motivo, $clave, $userId, $ultimoAjusteVisto): MovimientoInventario {
                $lote = Lote::query()->lockForUpdate()->findOrFail($loteId);

                // Primero la clave: un reenvío devuelve lo hecho, antes de mirar el saldo.
                if (($yaHecho = $this->conLaClave($clave)) !== null) {
                    return $this->mismoAjuste($yaHecho, $lote->id, $diferencia);
                }

                $producto = $this->catalogo->producto($lote->producto_id);
                if ($producto === null || $producto->condicionVenta->esControlEspecial() || ($producto->esMedicamento && ! $producto->clasificado)) {
                    $this->firmante->exigir($userId, 'Solo el regente ajusta el inventario de un medicamento de control especial o por clasificar.', 'inventario.ajustar_control_especial');
                }

                if ($ultimoAjusteVisto !== null) {
                    $otro = MovimientoInventario::query()
                        ->where('lote_id', $lote->id)
                        ->whereIn('tipo', [TipoMovimiento::AjustePositivo, TipoMovimiento::AjusteNegativo])
                        ->where('id', '>', $ultimoAjusteVisto)
                        ->latest('id')
                        ->first();
                    if ($otro !== null) {
                        throw AjusteRechazado::otroAjuste($otro->saldo_anterior, $otro->saldo_nuevo);
                    }
                }

                $anterior = $lote->cantidad_actual;
                $nuevo = $anterior + $diferencia;
                if ($nuevo < 0) {
                    throw AjusteRechazado::dejariaNegativo($anterior, -$diferencia);
                }

                $estadoAntes = $lote->estado;
                $lote->cantidad_actual = $nuevo;
                $lote->version++;
                if ($nuevo === 0 && $lote->estado === EstadoLote::Disponible) {
                    $lote->estado = EstadoLote::Agotado;
                } elseif ($nuevo > 0 && $lote->estado === EstadoLote::Agotado) {
                    $lote->estado = EstadoLote::Disponible;
                }
                $lote->save();

                $movimiento = (new MovimientoInventario)->forceFill([
                    'producto_id' => $lote->producto_id,
                    'lote_id' => $lote->id,
                    'tipo' => $diferencia > 0 ? TipoMovimiento::AjustePositivo : TipoMovimiento::AjusteNegativo,
                    'cantidad' => abs($diferencia),
                    'saldo_anterior' => $anterior,
                    'saldo_nuevo' => $nuevo,
                    'motivo' => $motivo,
                    'documento_tipo' => self::DOCUMENTO,
                    'documento_id' => $clave,
                    'user_id' => $userId,
                ]);
                $movimiento->save();

                $this->bitacora->registrar('lote.ajustado', $userId, 'lote', $lote->id,
                    ['cantidad_actual' => $anterior, 'estado' => $estadoAntes->value],
                    ['cantidad_actual' => $nuevo, 'estado' => $lote->estado->value, 'movimiento_id' => $movimiento->id],
                );

                return $movimiento;
            }, self::INTENTOS_ANTE_DEADLOCK);
        } catch (UniqueConstraintViolationException $error) {
            // El mismo ajuste entró por otro lado en ese instante.
            $yaHecho = $this->conLaClave($clave) ?? throw $error;

            return $this->mismoAjuste($yaHecho, $loteId, $diferencia);
        }
    }

    private function conLaClave(string $clave): ?MovimientoInventario
    {
        return MovimientoInventario::query()
            ->where('documento_tipo', self::DOCUMENTO)
            ->where('documento_id', $clave)
            ->first();
    }

    /** Lo ya hecho con esa clave tiene que ser este mismo ajuste. */
    private function mismoAjuste(MovimientoInventario $hecho, int $loteId, int $diferencia): MovimientoInventario
    {
        if ($hecho->lote_id !== $loteId || $hecho->tipo->signo() * $hecho->cantidad !== $diferencia) {
            throw AjusteRechazado::dato('cantidad', 'Este formulario ya guardó un ajuste distinto. Cierre el ajuste y vuelva a abrirlo.');
        }

        return $hecho;
    }
}
