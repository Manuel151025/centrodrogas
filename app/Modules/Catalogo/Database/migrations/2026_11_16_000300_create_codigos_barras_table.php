<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Códigos de barras aprendidos (HU-03.4, RF03-04; doc 03 §6.4 pendiente 3,
 * doc 07 #11). El maestro del INVIMA no trae el EAN: la primera vez que llega
 * una caja, quien recibe elige el producto y el código queda asociado; la
 * segunda, se reconoce solo.
 *
 * - Por droguería (cambia el doc 03, que lo ponía global en el maestro): lo
 *   que aprende una droguería, y sus errores, no le cambian lo que ve otra.
 * - Apunta al maestro (un medicamento: sirve aunque el producto se borre y se
 *   reactive, y servirá para activar escaneando) o al producto (lo que no es
 *   medicamento: pañales, aseo), nunca a los dos ni a ninguno (CHECK).
 * - Un código, un solo destino en la droguería (UNIQUE).
 * - No es inmutable: un código mal asociado lo quitan el regente o el
 *   administrador, y eso queda en la bitácora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('codigos_barras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->string('codigo', 14);
            $table->foreignId('catalogo_maestro_id')->nullable()->constrained('catalogo_maestro')->restrictOnDelete();
            $table->unsignedBigInteger('producto_id')->nullable();
            $table->foreignId('asociado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['drogueria_id', 'codigo'], 'codigos_barras_uno_por_drogueria');
            $table->index(['drogueria_id', 'catalogo_maestro_id']);
            $table->index(['drogueria_id', 'producto_id']);
            $table->foreign(['drogueria_id', 'producto_id'])->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE codigos_barras ADD CONSTRAINT codigos_barras_un_destino CHECK (
            (catalogo_maestro_id IS NOT NULL AND producto_id IS NULL) OR (catalogo_maestro_id IS NULL AND producto_id IS NOT NULL)
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_barras');
    }
};
