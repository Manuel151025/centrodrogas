<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\DecisionDuplicados;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Models\Importacion;
use App\Support\Autorizacion\Firmante;

/**
 * Qué hacer con las filas de productos que ya existen (HU-05.2, criterio 1):
 * actualizar su precio o dejarlos como están. Vale para todos los duplicados
 * de la lista.
 */
final class DecidirDuplicados
{
    public function __construct(private readonly Firmante $firmante) {}

    /** @throws ListaRechazada */
    public function handle(int $importacionId, DecisionDuplicados $decision, int $userId): void
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');

        $cambiadas = Importacion::query()->whereKey($importacionId)
            ->where('estado', EstadoImportacion::Analizada->value)
            ->update(['duplicados' => $decision->value, 'updated_at' => now()]);
        if ($cambiadas === 0) {
            throw ListaRechazada::archivo('Esa lista ya no está para revisar: vuelva a analizarla.');
        }
    }
}
