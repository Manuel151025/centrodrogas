<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * El acta de recepción técnica (HU-04.3, Res. 1403 de 2007; ADR-15).
 *
 * - `recepciones`: la cabecera, una por cada llegada de un proveedor con su
 *   factura: quién recibió y cuándo.
 * - `recepcion_items`: cada lote revisado, con lo que se verificó (empaque,
 *   temperatura de llegada, registro INVIMA vigente) y el resultado. Un lote
 *   aceptado apunta al lote que creó; uno rechazado no crea lote y lleva su
 *   motivo: esa es la constancia del rechazo.
 * - Las dos son inmutables (regla 8): un acta no se corrige, se hace otra.
 * - El renglón guarda copia de lo que se leyó (nombre, registro sanitario,
 *   su estado y vencimiento, si exigía cadena de frío): si el INVIMA cambia
 *   el nombre o el producto se borra, el acta vieja sigue diciendo lo mismo.
 * - `clave_idempotencia`: la misma recepción enviada dos veces (una
 *   respuesta perdida y el reintento) no duplica el inventario (regla 10).
 * - Claves compuestas con `drogueria_id`: un acta solo nombra proveedores,
 *   productos y lotes de su misma droguería.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recepciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('proveedor_id');
            $table->string('numero_factura', 50);
            $table->foreignId('recibido_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('recibida_at');
            $table->string('observaciones', 500)->nullable();
            $table->string('clave_idempotencia', 36);
            $table->string('correlation_id', 36);
            $table->timestamp('created_at')->nullable();

            $table->unique(['drogueria_id', 'id']);
            $table->unique(['drogueria_id', 'clave_idempotencia'], 'recepciones_una_por_clave');
            $table->index(['drogueria_id', 'proveedor_id', 'numero_factura']);
            $table->index(['drogueria_id', 'proveedor_id', 'recibida_at']);
            $table->foreign(['drogueria_id', 'proveedor_id'])->references(['drogueria_id', 'id'])->on('proveedores')->restrictOnDelete();
        });

        Schema::create('recepcion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('recepcion_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('producto_nombre');
            $table->string('numero_lote', 50);
            $table->date('fecha_vencimiento');
            $table->boolean('vencimiento_solo_mes');
            $table->unsignedInteger('cantidad');
            $table->decimal('costo_unitario', 12, 2);
            $table->boolean('empaque_bueno');
            $table->decimal('temperatura_llegada', 4, 1)->nullable();
            $table->boolean('requeria_frio');
            $table->string('registro_sanitario', 50)->nullable();
            $table->string('registro_estado', 50)->nullable();
            $table->date('registro_vence')->nullable();
            $table->boolean('registro_vigente');
            $table->string('resultado', 20);
            $table->string('motivo_rechazo', 500)->nullable();
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['drogueria_id', 'recepcion_id']);
            $table->index(['drogueria_id', 'producto_id']);
            $table->unique('lote_id');
            $table->foreign(['drogueria_id', 'recepcion_id'])->references(['drogueria_id', 'id'])->on('recepciones')->restrictOnDelete();
            $table->foreign(['drogueria_id', 'producto_id'])->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
            // El lote es del mismo producto del renglón, y de la misma droguería.
            $table->foreign(['drogueria_id', 'producto_id', 'lote_id'])->references(['drogueria_id', 'producto_id', 'id'])->on('lotes')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE recepcion_items ADD CONSTRAINT recepcion_items_cantidad_positiva CHECK (cantidad > 0)');
        // Aceptado: con lote y sin motivo. Rechazado: sin lote y con motivo.
        DB::statement("ALTER TABLE recepcion_items ADD CONSTRAINT recepcion_items_resultado_coherente CHECK (
            (resultado = 'aceptado' AND lote_id IS NOT NULL AND motivo_rechazo IS NULL)
            OR (resultado = 'rechazado' AND lote_id IS NULL AND motivo_rechazo IS NOT NULL)
        )");
        // Un aceptado tuvo que pasar la revisión: empaque bueno y registro vigente.
        DB::statement("ALTER TABLE recepcion_items ADD CONSTRAINT recepcion_items_aceptado_revisado CHECK (
            resultado <> 'aceptado' OR (empaque_bueno = 1 AND registro_vigente = 1)
        )");

        foreach (['recepciones', 'recepcion_items'] as $tabla) {
            DB::unprepared("CREATE TRIGGER {$tabla}_sin_update BEFORE UPDATE ON {$tabla}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: un acta no se corrige, se hace otra'");
            DB::unprepared("CREATE TRIGGER {$tabla}_sin_delete BEFORE DELETE ON {$tabla}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: no se borra'");
        }
    }

    public function down(): void
    {
        foreach (['recepcion_items', 'recepciones'] as $tabla) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabla}_sin_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabla}_sin_delete");
        }
        Schema::dropIfExists('recepcion_items');
        Schema::dropIfExists('recepciones');
    }
};
