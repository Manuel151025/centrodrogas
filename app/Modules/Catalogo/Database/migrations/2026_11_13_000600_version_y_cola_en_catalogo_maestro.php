<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lo que la revisión de HU-03.2 encontró en el maestro:
 *
 * - `version` (bloqueo optimista, regla 9 del CLAUDE.md): la clasificación
 *   del regente y la importación mensual escriben la misma fila. Cada
 *   escritura la sube; el regente solo guarda si la fila sigue siendo la que
 *   vio. Sin esto, clasificaba un inyectable mirando la ficha de una tableta.
 * - Índice (clasificado_at, nombre_comercial): la cola recorre lo que está
 *   por clasificar en orden de nombre; sin índice, cada página ordenaba las
 *   37.000 filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0)->after('clasificado_por');
            $table->index(['clasificado_at', 'nombre_comercial'], 'maestro_cola_por_clasificar');
        });
    }

    public function down(): void
    {
        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->dropIndex('maestro_cola_por_clasificar');
            $table->dropColumn('version');
        });
    }
};
