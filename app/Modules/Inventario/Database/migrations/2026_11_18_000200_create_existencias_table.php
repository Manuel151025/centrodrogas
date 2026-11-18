<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * `existencias`: lo que Inventario sabe de un producto además de sus lotes
 * (ADR-11, ADR-12 punto 4). Nace con su primer uso, el stock mínimo
 * (HU-04.8, RF04-09). La ubicación física llegará con la lista de
 * alistamiento (RF09-04).
 *
 * - Lo vendible NO se guarda aquí: sale de los lotes (ADR-12).
 * - Una fila por producto y droguería; si no hay fila, el producto no tiene
 *   mínimo.
 * - `stock_minimo` nulo es «sin mínimo»; si tiene valor, es positivo.
 * - `version`: dos personas cambiando el mínimo a la vez no se pisan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('existencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('producto_id');
            $table->unsignedInteger('stock_minimo')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();

            $table->unique(['drogueria_id', 'producto_id']);
            $table->index(['drogueria_id', 'stock_minimo']);
            $table->foreign(['drogueria_id', 'producto_id'])->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE existencias ADD CONSTRAINT existencias_minimo_positivo CHECK (stock_minimo IS NULL OR stock_minimo > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('existencias');
    }
};
