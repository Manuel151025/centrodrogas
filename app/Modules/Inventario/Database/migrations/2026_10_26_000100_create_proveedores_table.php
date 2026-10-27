<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Proveedores de cada droguería (doc 03 §6.5). La recepción técnica exige
 * saber a quién se le compró cada lote (Res. 1403 de 2007).
 *
 * El NIT no se repite dentro de una droguería. UNIQUE(drogueria_id, id) existe
 * para que un lote solo pueda apuntar a un proveedor de su misma droguería.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->string('nombre', 150);
            $table->string('nit', 20);
            $table->string('contacto', 150)->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('formato_lista', 20)->default('ninguno');
            $table->unsignedSmallInteger('dias_entrega')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['drogueria_id', 'nit']);
            $table->unique(['drogueria_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedores');
    }
};
