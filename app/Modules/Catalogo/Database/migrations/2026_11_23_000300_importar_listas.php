<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Importar una lista ya analizada (HU-05.3, RF05-05 y RF05-10).
 *
 * Por fila, lo que pasó al importarla:
 * - `resultado`: hecho | ignorada | fallo | sin_resolver. Nulo mientras no
 *   se ha importado: así la importación se reanuda donde iba si el worker se
 *   cae, sin repetir filas.
 * - `mensaje`: el motivo de un fallo, o un aviso de una fila hecha (el código
 *   de barras no se pudo asociar).
 * - `creo_producto`: el producto lo creó o lo activó esta importación;
 *   `precio_antes`: el precio que tenía el producto antes de cambiarlo. Es lo
 *   que necesita deshacerla (HU-05.4).
 * - `codigo_asociado`: esta importación le asoció el código de barras.
 *
 * Por importación: quién la confirmó y cuándo, cuándo terminó, y por qué se
 * detuvo si se detuvo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importacion_filas', function (Blueprint $table) {
            $table->string('resultado', 12)->nullable()->after('resuelto_at');
            $table->string('mensaje', 255)->nullable()->after('resultado');
            $table->boolean('creo_producto')->default(false)->after('mensaje');
            $table->boolean('codigo_asociado')->default(false)->after('creo_producto');
            $table->decimal('precio_antes', 12, 2)->nullable()->after('codigo_asociado');
            $table->index(['importacion_id', 'resultado', 'numero']);
        });

        Schema::table('importaciones', function (Blueprint $table) {
            $table->foreignId('confirmado_por')->nullable()->after('analisis')->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmado_at')->nullable()->after('confirmado_por');
            $table->timestamp('terminado_at')->nullable()->after('confirmado_at');
            $table->string('error_importacion', 255)->nullable()->after('terminado_at');
        });
    }

    public function down(): void
    {
        Schema::table('importaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmado_por');
            $table->dropColumn(['confirmado_at', 'terminado_at', 'error_importacion']);
        });
        Schema::table('importacion_filas', function (Blueprint $table) {
            $table->dropIndex(['importacion_id', 'resultado', 'numero']);
            $table->dropColumn(['resultado', 'mensaje', 'creo_producto', 'codigo_asociado', 'precio_antes']);
        });
    }
};
