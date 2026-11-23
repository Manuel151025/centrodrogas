<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * El inventario inicial (HU-05.7, ADR-16): lo que ya está en los estantes el
 * día que arranca el sistema, lote por lote, con actas que firma el regente,
 * mientras el inventario inicial está abierto.
 *
 * - `lotes.origen` (compra | inventario_inicial): un lote de compra exige
 *   proveedor y costo (CHECK en la base); uno del inventario inicial no tiene
 *   proveedor y su costo puede no saberse. Por eso `proveedor_id` y
 *   `costo_unitario` pasan a admitir nulo. Lo que valora a costo (la baja,
 *   los vencimientos) dice «sin costo».
 * - `inventarios_iniciales` y `inventario_inicial_items`: el acta, inmutable
 *   (triggers), como la de recepción (ADR-15). Un renglón apto apunta a su
 *   lote; uno no apto lleva su motivo, y apunta a su lote si entró para la
 *   baja (vencido o sin vida útil) o a ninguno (registro INVIMA no vigente).
 * - `cierres_inventario_inicial`: el regente cierra el inventario inicial de
 *   la droguería cuando terminó de contar, una vez y para siempre. Después,
 *   lo que llega entra por la recepción y las diferencias, con un ajuste.
 *
 * El `down()` no se revierte con datos (lotes sin proveedor o sin costo):
 * para volver atrás se restaura la copia (doc 11 §6).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const INMUTABLES = ['inventarios_iniciales', 'inventario_inicial_items', 'cierres_inventario_inicial'];

    public function up(): void
    {
        Schema::table('lotes', function (Blueprint $table) {
            $table->dropForeign(['drogueria_id', 'proveedor_id']);
        });
        Schema::table('lotes', function (Blueprint $table) {
            $table->unsignedBigInteger('proveedor_id')->nullable()->change();
            $table->decimal('costo_unitario', 12, 2)->nullable()->change();
            $table->string('origen', 20)->default('compra')->after('proveedor_id');
            $table->foreign(['drogueria_id', 'proveedor_id'])->references(['drogueria_id', 'id'])->on('proveedores')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE lotes ADD CONSTRAINT lotes_origen_valido CHECK (origen IN ('compra', 'inventario_inicial'))");
        DB::statement("ALTER TABLE lotes ADD CONSTRAINT lotes_compra_con_proveedor_y_costo CHECK (origen <> 'compra' OR (proveedor_id IS NOT NULL AND costo_unitario IS NOT NULL))");
        DB::statement("ALTER TABLE lotes ADD CONSTRAINT lotes_inicial_sin_proveedor CHECK (origen <> 'inventario_inicial' OR proveedor_id IS NULL)");

        Schema::table('acta_baja_items', function (Blueprint $table) {
            $table->decimal('costo_unitario', 12, 2)->nullable()->change();
        });

        Schema::create('inventarios_iniciales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->string('registro_firmante', 50);
            $table->timestamp('registrado_at');
            $table->string('observaciones', 500)->nullable();
            $table->string('clave_idempotencia', 36);
            $table->string('correlation_id', 36);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['drogueria_id', 'clave_idempotencia'], 'inv_inicial_clave_unica');
            $table->unique(['drogueria_id', 'id'], 'inv_inicial_drogueria_id_unica');
            $table->index(['drogueria_id', 'registrado_at'], 'inv_inicial_fecha_idx');
        });

        Schema::create('inventario_inicial_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('inventario_inicial_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('producto_nombre', 255);
            $table->string('numero_lote', 50);
            $table->date('fecha_vencimiento');
            $table->boolean('vencimiento_solo_mes');
            $table->unsignedInteger('cantidad');
            $table->decimal('costo_unitario', 12, 2)->nullable();
            $table->string('registro_sanitario', 50)->nullable();
            $table->string('registro_estado', 50)->nullable();
            $table->date('registro_vence')->nullable();
            $table->boolean('registro_vigente');
            $table->boolean('requeria_frio');
            $table->string('resultado', 10);
            $table->string('motivo', 255)->nullable();
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['drogueria_id', 'inventario_inicial_id'], 'inv_inicial_items_acta_idx');
            $table->unique('lote_id', 'inv_inicial_items_un_lote');
            $table->foreign(['drogueria_id', 'inventario_inicial_id'], 'inv_inicial_items_acta_fk')->references(['drogueria_id', 'id'])->on('inventarios_iniciales')->restrictOnDelete();
            $table->foreign(['drogueria_id', 'producto_id'], 'inv_inicial_items_producto_fk')->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['drogueria_id', 'producto_id', 'lote_id'], 'inv_inicial_items_lote_fk')->references(['drogueria_id', 'producto_id', 'id'])->on('lotes')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE inventario_inicial_items ADD CONSTRAINT inventario_inicial_items_cantidad_positiva CHECK (cantidad > 0)');
        DB::statement("ALTER TABLE inventario_inicial_items ADD CONSTRAINT inventario_inicial_items_resultado_coherente CHECK (
            (resultado = 'apto' AND lote_id IS NOT NULL AND motivo IS NULL AND registro_vigente = 1)
            OR (resultado = 'no_apto' AND motivo IS NOT NULL)
        )");
        // Sin registro vigente no hay lote: no hay cómo venderlo ni darlo de baja por aquí.
        DB::statement('ALTER TABLE inventario_inicial_items ADD CONSTRAINT inventario_inicial_items_sin_registro_sin_lote CHECK (registro_vigente = 1 OR lote_id IS NULL)');

        Schema::create('cierres_inventario_inicial', function (Blueprint $table) {
            $table->foreignId('drogueria_id')->primary()->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('cerrado_por')->constrained('users')->restrictOnDelete();
            $table->string('registro_firmante', 50);
            $table->timestamp('cerrado_at');
            $table->string('correlation_id', 36);
            $table->timestamp('created_at')->useCurrent();
        });

        foreach (self::INMUTABLES as $tabla) {
            DB::unprepared("CREATE TRIGGER {$tabla}_sin_update BEFORE UPDATE ON {$tabla}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: no se actualiza'");
            DB::unprepared("CREATE TRIGGER {$tabla}_sin_delete BEFORE DELETE ON {$tabla}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: no se borra'");
        }
    }

    public function down(): void
    {
        foreach (self::INMUTABLES as $tabla) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabla}_sin_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabla}_sin_delete");
        }
        Schema::dropIfExists('cierres_inventario_inicial');
        Schema::dropIfExists('inventario_inicial_items');
        Schema::dropIfExists('inventarios_iniciales');

        Schema::table('acta_baja_items', function (Blueprint $table) {
            $table->decimal('costo_unitario', 12, 2)->nullable(false)->change();
        });
        DB::statement('ALTER TABLE lotes DROP CHECK lotes_inicial_sin_proveedor');
        DB::statement('ALTER TABLE lotes DROP CHECK lotes_compra_con_proveedor_y_costo');
        DB::statement('ALTER TABLE lotes DROP CHECK lotes_origen_valido');
        Schema::table('lotes', function (Blueprint $table) {
            $table->dropForeign(['drogueria_id', 'proveedor_id']);
        });
        Schema::table('lotes', function (Blueprint $table) {
            $table->dropColumn('origen');
            $table->unsignedBigInteger('proveedor_id')->nullable(false)->change();
            $table->decimal('costo_unitario', 12, 2)->nullable(false)->change();
            $table->foreign(['drogueria_id', 'proveedor_id'])->references(['drogueria_id', 'id'])->on('proveedores')->restrictOnDelete();
        });
    }
};
