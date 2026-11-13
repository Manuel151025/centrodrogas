<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Desde HU-00 todo movimiento lleva el correlation_id de lo que lo causó, y
 * no hay movimientos anteriores en producción: la columna deja de admitir
 * nulo, para que un INSERT escrito a mano tampoco la deje vacía.
 *
 * Un ALTER TABLE no dispara los triggers de inmutabilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->string('correlation_id', 36)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->string('correlation_id', 36)->nullable()->change();
        });
    }
};
