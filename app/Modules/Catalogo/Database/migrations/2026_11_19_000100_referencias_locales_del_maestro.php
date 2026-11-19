<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Referencias locales del maestro (HU-03.6, RF03-07; doc 03 §6.4 pendientes 2
 * y 10, decididos en v2.4).
 *
 * - `origen`: `invima` (lo que trae la importación, de todas las droguerías) o
 *   `local` (lo crea el regente de una droguería para un medicamento que
 *   todavía no está en el listado). Una local lleva `drogueria_id` y solo la
 *   ve quien la creó; una del INVIMA no lleva droguería. La base lo hace
 *   cumplir con un CHECK.
 * - `cum_invima`: el CUM que el regente escribió, si lo conoce. Cuando la
 *   importación trae ese CUM, se propone fusionar (`fusion_propuesta_con`) y
 *   el regente confirma (`fusionada_con`): la local queda como historia y sus
 *   productos pasan a la del INVIMA.
 * - Una local entra clasificada (no pasa por la cola): el CHECK de la
 *   clasificación ya lo cubre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->string('origen', 10)->default('invima')->after('cum');
            $table->foreignId('drogueria_id')->nullable()->after('origen')->constrained('droguerias')->restrictOnDelete();
            $table->string('cum_invima', 30)->nullable()->after('drogueria_id');
            $table->foreignId('creado_por')->nullable()->after('clasificado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('fusion_propuesta_con')->nullable()->after('creado_por')->constrained('catalogo_maestro')->restrictOnDelete();
            $table->foreignId('fusionada_con')->nullable()->after('fusion_propuesta_con')->constrained('catalogo_maestro')->restrictOnDelete();

            $table->index(['drogueria_id', 'origen']);
            $table->index('cum_invima');
        });

        DB::statement("ALTER TABLE catalogo_maestro ADD CONSTRAINT catalogo_maestro_origen_coherente CHECK (
            (origen = 'invima' AND drogueria_id IS NULL AND creado_por IS NULL)
            OR (origen = 'local' AND drogueria_id IS NOT NULL AND creado_por IS NOT NULL)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE catalogo_maestro DROP CHECK catalogo_maestro_origen_coherente');
        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->dropForeign(['drogueria_id']);
            $table->dropForeign(['creado_por']);
            $table->dropForeign(['fusion_propuesta_con']);
            $table->dropForeign(['fusionada_con']);
            $table->dropIndex(['drogueria_id', 'origen']);
            $table->dropIndex(['cum_invima']);
            $table->dropColumn(['origen', 'drogueria_id', 'cum_invima', 'creado_por', 'fusion_propuesta_con', 'fusionada_con']);
        });
    }
};
