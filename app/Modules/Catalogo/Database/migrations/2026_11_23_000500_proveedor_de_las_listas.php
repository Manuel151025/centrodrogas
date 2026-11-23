<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Recordar el mapeo de cada proveedor (HU-05.5, RF05-04).
 *
 * - `importaciones.proveedor_id`: de qué proveedor es la lista, si se dijo.
 * - `importaciones.encabezados`: la fila de encabezados de la hoja mapeada,
 *   columna por columna. La guarda MapearLista, que tiene el archivo a mano:
 *   al terminar la importación el archivo se borra.
 *
 * No hay tabla de plantillas: la plantilla de un proveedor es su última
 * lista importada (no deshecha) en la que algo se importó, con su hoja, su
 * fila de encabezados, su mapeo y estos encabezados (ListasSubidas). Así
 * deshacer una importación con el mapeo equivocado también se lleva su
 * plantilla, y no hay dos lugares que se contradigan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones', function (Blueprint $table) {
            $table->unsignedBigInteger('proveedor_id')->nullable()->after('user_id');
            $table->json('encabezados')->nullable()->after('mapeo');
            $table->index(['drogueria_id', 'proveedor_id', 'estado', 'terminado_at'], 'importaciones_plantilla_idx');
            $table->foreign(['drogueria_id', 'proveedor_id'], 'importaciones_proveedor_foreign')
                ->references(['drogueria_id', 'id'])->on('proveedores')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('importaciones', function (Blueprint $table) {
            $table->dropForeign('importaciones_proveedor_foreign');
            $table->dropIndex('importaciones_plantilla_idx');
            $table->dropColumn(['proveedor_id', 'encabezados']);
        });
    }
};
