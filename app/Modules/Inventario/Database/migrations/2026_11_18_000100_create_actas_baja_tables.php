<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * El acta de baja por vencimiento (HU-04.7, RF04-07; decisión del regente).
 *
 * - `actas_baja`: la cabecera. Se registra al entregar los vencidos al gestor
 *   de residuos: su nombre, el número de su certificado o remisión y el día
 *   de la entrega. La firma el regente.
 * - `acta_baja_items`: cada lote dado de baja, con copia de lo que era
 *   (nombre del producto, lote, vencimiento, unidades y costo): si el producto
 *   se borra o cambia de nombre, el acta sigue diciendo lo mismo.
 * - Las dos son inmutables (regla 8): un acta no se corrige, se hace otra.
 * - `clave_idempotencia`: la misma baja enviada dos veces se registra una
 *   (regla 10).
 * - Claves compuestas con `drogueria_id`: un acta solo nombra productos y
 *   lotes de su misma droguería.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actas_baja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->string('gestor', 150);
            $table->string('certificado_gestor', 60);
            $table->date('entregado_el');
            $table->foreignId('firmado_por')->constrained('users')->restrictOnDelete();
            // El registro con el que firmó ese día: si después cambia, el acta dice el de entonces.
            $table->string('registro_firmante', 50);
            $table->string('clave_idempotencia', 36);
            $table->string('correlation_id', 36);
            $table->timestamp('created_at')->nullable();

            $table->unique(['drogueria_id', 'id']);
            $table->unique(['drogueria_id', 'clave_idempotencia'], 'actas_baja_una_por_clave');
            $table->index(['drogueria_id', 'entregado_el']);
        });

        Schema::create('acta_baja_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('acta_baja_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id');
            $table->string('producto_nombre');
            $table->string('numero_lote', 50);
            $table->date('fecha_vencimiento');
            $table->unsignedInteger('cantidad');
            $table->decimal('costo_unitario', 12, 2);
            $table->timestamp('created_at')->nullable();

            $table->index(['drogueria_id', 'acta_baja_id']);
            $table->unique(['acta_baja_id', 'lote_id'], 'acta_baja_items_un_lote_por_acta');
            $table->foreign(['drogueria_id', 'acta_baja_id'])->references(['drogueria_id', 'id'])->on('actas_baja')->restrictOnDelete();
            // El lote es del mismo producto del renglón, y de la misma droguería.
            $table->foreign(['drogueria_id', 'producto_id', 'lote_id'])->references(['drogueria_id', 'producto_id', 'id'])->on('lotes')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE acta_baja_items ADD CONSTRAINT acta_baja_items_cantidad_positiva CHECK (cantidad > 0)');

        foreach (['actas_baja', 'acta_baja_items'] as $tabla) {
            DB::unprepared("CREATE TRIGGER {$tabla}_sin_update BEFORE UPDATE ON {$tabla}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: un acta no se corrige, se hace otra'");
            DB::unprepared("CREATE TRIGGER {$tabla}_sin_delete BEFORE DELETE ON {$tabla}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: no se borra'");
        }
    }

    public function down(): void
    {
        foreach (['acta_baja_items', 'actas_baja'] as $tabla) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabla}_sin_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabla}_sin_delete");
        }
        Schema::dropIfExists('acta_baja_items');
        Schema::dropIfExists('actas_baja');
    }
};
