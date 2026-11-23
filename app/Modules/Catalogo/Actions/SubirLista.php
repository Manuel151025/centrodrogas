<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ArchivoDeLista;
use App\Modules\Catalogo\Importacion\FormatoLista;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Inventario\Contracts\ConsultaProveedores;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * El administrador sube una lista de productos (HU-05.1, RF05-01).
 *
 * - Se revisa antes de leerla (ArchivoDeLista: tipo real, tamaño, zip bomba).
 * - Se copia al disco privado con un nombre aleatorio; el nombre con el que
 *   llegó solo se guarda para mostrarlo. Un CSV se guarda ya en UTF-8,
 *   decidido con el archivo entero.
 * - La primera hoja se recorre completa: así se sabe al subirla que se lee y
 *   que no pasa de las 5 000 filas, y no al importar. Las hojas quedan en el
 *   borrador, para no abrir el libro otra vez solo para listarlas.
 * - Queda como borrador hasta que se confirma (HU-05.3) o se cancela.
 *
 * Pide los mismos permisos que crear un producto y ponerle precio: importar
 * hace las dos cosas.
 */
final class SubirLista
{
    public const CARPETA = 'importaciones';

    public function __construct(
        private readonly Firmante $firmante,
        private readonly LectorDeListas $lector,
        private readonly ConsultaProveedores $proveedores,
    ) {}

    /**
     * @param  string  $ruta  el archivo recibido (temporal)
     * @param  string  $nombreOriginal  como se llamaba en el equipo de quien lo subió
     * @param  int|null  $proveedorId  de qué proveedor es, si se dice: su plantilla se aplica (HU-05.5)
     *
     * @throws ListaRechazada
     */
    public function handle(string $ruta, string $nombreOriginal, int $userId, ?int $proveedorId = null): Importacion
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');
        if ($proveedorId !== null && ! array_key_exists($proveedorId, $this->proveedores->activos())) {
            throw ListaRechazada::dato('proveedor', 'Elija uno de los proveedores de la lista.');
        }

        $formato = ArchivoDeLista::verificar($ruta, $nombreOriginal);
        $huella = (string) hash_file('sha256', $ruta);

        $destino = self::CARPETA.'/'.Str::uuid().'.'.$formato->value;
        $disco = Storage::disk('local');
        $guardado = $formato === FormatoLista::Csv
            ? $disco->put($destino, ArchivoDeLista::csvEnUtf8((string) file_get_contents($ruta)))
            : $this->copiar($ruta, $destino);
        if (! $guardado) {
            throw ListaRechazada::archivo('No se pudo guardar el archivo en el servidor. Intente otra vez en un momento.');
        }

        try {
            $guardada = $disco->path($destino);
            $hojas = $this->lector->hojas($guardada, $formato);
            if ($hojas === []) {
                throw ListaRechazada::archivo('El archivo no tiene hojas.');
            }
            $this->lector->contarFilasConDatos($guardada, $formato, $hojas[0]);

            $importacion = new Importacion;
            $importacion->forceFill([
                'user_id' => $userId,
                'proveedor_id' => $proveedorId,
                'archivo_nombre' => self::nombreParaMostrar($nombreOriginal),
                'archivo_ruta' => $destino,
                'archivo_huella' => $huella,
                'formato' => $formato,
                'hojas' => $hojas,
                'hoja' => $hojas[0],
                'fila_encabezados' => 1,
                'estado' => EstadoImportacion::Borrador,
            ])->save();
        } catch (Throwable $error) {
            $disco->delete($destino);

            throw $error;
        }

        return $importacion;
    }

    private function copiar(string $ruta, string $destino): bool
    {
        $origen = fopen($ruta, 'rb');
        if ($origen === false) {
            return false;
        }
        try {
            return Storage::disk('local')->writeStream($destino, $origen);
        } finally {
            if (is_resource($origen)) {
                fclose($origen);
            }
        }
    }

    /** Solo el nombre, sin carpetas ni caracteres de control, y como mucho 255 caracteres. */
    private static function nombreParaMostrar(string $nombre): string
    {
        $nombre = basename(str_replace('\\', '/', $nombre));
        $nombre = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', mb_scrub($nombre, 'UTF-8')));

        return mb_substr($nombre === '' ? 'lista' : $nombre, 0, 255);
    }
}
