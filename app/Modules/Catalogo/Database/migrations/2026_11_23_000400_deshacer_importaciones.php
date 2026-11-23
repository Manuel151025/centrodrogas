<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Deshacer una importación en las 24 horas siguientes (HU-05.4, RF05-11).
 *
 * Por fila:
 * - `precio_anterior_antes`: el precio tachado que tenía el producto antes de
 *   que la importación le cambiara el precio; con `precio_antes`, es lo que
 *   se le devuelve.
 * - `deshecho`: deshecha | no_se_pudo. Nulo mientras no se ha deshecho: así
 *   deshacer se reanuda donde iba, sin repetir filas.
 * - `mensaje_deshacer`: por qué no se pudo, o un aviso.
 * - `version_importada`: la `version` en que la importación dejó el producto.
 *   Deshacer se la pasa a las acciones del panel (RetirarProducto,
 *   CambiarPrecio): si alguien lo cambió después, su bloqueo optimista lo
 *   rechaza y la fila no se toca. Nula en las filas importadas antes de
 *   esta migración: esas no se deshacen.
 *
 * Por importación: quién la deshizo, cuándo lo pidió, cuándo terminó, por
 * qué se detuvo si se detuvo, y el `correlation_id` de la petición que la
 * pidió: todo lo que haga la reversión lo lleva, también si se reanuda.

 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importacion_filas', function (Blueprint $table) {
            $table->decimal('precio_anterior_antes', 12, 2)->nullable()->after('precio_antes');
            $table->string('deshecho', 12)->nullable()->after('precio_anterior_antes');
            $table->string('mensaje_deshacer', 255)->nullable()->after('deshecho');
            $table->unsignedInteger('version_importada')->nullable()->after('mensaje_deshacer');
        });

        Schema::table('importaciones', function (Blueprint $table) {
            $table->foreignId('deshecha_por')->nullable()->after('error_importacion')->constrained('users')->restrictOnDelete();
            $table->timestamp('deshacer_at')->nullable()->after('deshecha_por');
            $table->timestamp('deshecha_at')->nullable()->after('deshacer_at');
            $table->string('error_deshacer', 255)->nullable()->after('deshecha_at');
            $table->string('deshacer_correlation_id', 36)->nullable()->after('error_deshacer');
        });
    }

    public function down(): void
    {
        Schema::table('importaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deshecha_por');
            $table->dropColumn(['deshacer_at', 'deshecha_at', 'error_deshacer', 'deshacer_correlation_id']);
        });
        Schema::table('importacion_filas', function (Blueprint $table) {
            $table->dropColumn(['precio_anterior_antes', 'deshecho', 'mensaje_deshacer', 'version_importada']);
        });
    }
};
