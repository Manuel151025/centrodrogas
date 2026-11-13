<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Movimientos de inventario (doc 03 §6.5): tabla INMUTABLE. Nada se corrige
 * editando; todo se corrige con un movimiento nuevo (RF04-05).
 *
 * - La inmutabilidad la hace cumplir la base con dos triggers, no solo el
 *   modelo: un UPDATE o un DELETE escrito a mano también falla. TRUNCATE no
 *   dispara triggers; en producción el usuario de la aplicación no debe tener
 *   ese privilegio sobre esta tabla.
 * - `cantidad` es la magnitud; el signo lo da el tipo (TipoMovimiento::signo()).
 *   Los saldos son del lote y nunca negativos.
 * - La clave hacia el lote es compuesta (drogueria_id, producto_id, lote_id):
 *   un movimiento no puede decir otra droguería ni otro producto que su lote.
 * - Idempotencia por documento (regla 10): una misma venta no descuenta dos
 *   veces el mismo lote. UNIQUE(drogueria, documento, tipo, lote).
 * - `correlation_id` lo llena el modelo al crearse; desde HU-00 es obligatorio
 *   (migración 2026_11_13_000200).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id');
            $table->string('tipo', 30);
            $table->unsignedInteger('cantidad');
            $table->unsignedInteger('saldo_anterior');
            $table->unsignedInteger('saldo_nuevo');
            $table->string('motivo')->nullable();
            $table->string('documento_tipo', 30)->nullable();
            $table->string('documento_id', 50)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('correlation_id', 36)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['producto_id', 'created_at']);
            $table->index(['drogueria_id', 'created_at']);
            $table->unique(['drogueria_id', 'documento_tipo', 'documento_id', 'tipo', 'lote_id'], 'movimientos_documento_unico');
            $table->foreign(['drogueria_id', 'producto_id', 'lote_id'])->references(['drogueria_id', 'producto_id', 'id'])->on('lotes')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE movimientos_inventario ADD CONSTRAINT movimientos_cantidad_positiva CHECK (cantidad > 0)');

        DB::unprepared("
            CREATE TRIGGER movimientos_inventario_sin_update BEFORE UPDATE ON movimientos_inventario
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'movimientos_inventario es inmutable: se corrige con un movimiento nuevo'
        ");
        DB::unprepared("
            CREATE TRIGGER movimientos_inventario_sin_delete BEFORE DELETE ON movimientos_inventario
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'movimientos_inventario es inmutable: no se borra'
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
    }
};
