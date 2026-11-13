<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * El maestro, ajustado a lo que trae de verdad el archivo «Código Único de
 * Medicamentos Vigentes» del INVIMA (HU-03.1, doc 01 §13.2), medido sobre el
 * archivo de noviembre de 2026:
 *
 * - Una combinación junta hasta 29 principios activos: unidos miden hasta
 *   1.206 caracteres (p99: 254). `principio_activo` y `concentracion` pasan a
 *   TEXT, y el índice de `principio_activo` se va: la búsqueda tolerante a
 *   errores se diseña en HU-03.3.
 * - La descripción comercial llega a 739 caracteres; la vía de administración
 *   puede ser varias.
 * - `unidad_medida` sale: en una combinación cada principio tiene la suya, y
 *   van dentro de `concentracion` ("500 mg + 65 mg").
 * - `estado_cum`: el INVIMA marca si la presentación se sigue comercializando.
 * - `clasificado_at` y `clasificado_por`: la fuente no trae condición de venta
 *   ni cadena de frío, así que lo que llega entra *por clasificar* hasta que
 *   el regente decide (HU-03.2).
 * - El lado seguro lo garantiza la base: sin clasificar, solo puede ser bajo
 *   fórmula o control especial, y con cadena de frío. Ningún camino, tampoco
 *   un INSERT a mano, deja un medicamento sin clasificar en venta libre o a
 *   domicilio. (Que además no se venda ni se publique lo decide el motor.)
 * - El DDL de MySQL no es transaccional: si ya hubiera filas que no cumplen
 *   el CHECK, la migración quedaría a medias. Por eso las busca antes de
 *   tocar nada y se niega con un mensaje claro.
 */
return new class extends Migration
{
    public function up(): void
    {
        $incumplen = DB::table('catalogo_maestro')
            ->where(fn ($q) => $q->where('condicion_venta', 'venta_libre')->orWhere('requiere_cadena_frio', false))
            ->count();

        if ($incumplen > 0) {
            throw new RuntimeException("Hay {$incumplen} filas del maestro en venta libre o sin cadena de frío que nadie ha clasificado: esta migración las dejaría por clasificar del lado inseguro. Revísalas antes de migrar.");
        }

        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->dropIndex(['principio_activo']);
        });

        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->text('principio_activo')->change();
            $table->text('concentracion')->nullable()->change();
            $table->string('via_administracion')->nullable()->change();
            $table->string('presentacion_comercial', 800)->nullable()->change();
            $table->dropColumn('unidad_medida');
            $table->string('estado_cum', 20)->nullable()->after('vence_registro');
            $table->timestamp('clasificado_at')->nullable()->after('estado_cum');
            $table->foreignId('clasificado_por')->nullable()->after('clasificado_at')->constrained('users')->restrictOnDelete();
        });

        DB::statement("
            ALTER TABLE catalogo_maestro ADD CONSTRAINT maestro_sin_clasificar_del_lado_seguro
            CHECK (clasificado_at IS NOT NULL OR (condicion_venta IN ('bajo_formula', 'control_especial') AND requiere_cadena_frio = 1))
        ");
    }

    /**
     * Quita lo agregado, pero deja como TEXT y con su largo actual las columnas
     * que se ampliaron: volver a 255 o 500 caracteres truncaría (o rechazaría)
     * lo que el INVIMA ya escribió.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE catalogo_maestro DROP CHECK maestro_sin_clasificar_del_lado_seguro');

        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->dropConstrainedForeignId('clasificado_por');
            $table->dropColumn(['clasificado_at', 'estado_cum']);
            $table->string('unidad_medida', 50)->nullable()->after('concentracion');
        });
    }
};
