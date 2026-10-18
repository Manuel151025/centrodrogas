<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Registro profesional del personal sanitario (doc 03 §6.3, RF01-09).
 *
 * Una fila por registro: al renovarlo se agrega una fila nueva, así queda la
 * historia de con qué registro se validó cada fórmula. La vigencia se revisa
 * en cada uso del permiso formulas.validar (RF02-04).
 *
 * `restrictOnDelete`: el registro es evidencia de quién estaba habilitado
 * para validar; no desaparece con el usuario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_sanitario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('numero_registro', 50);
            $table->string('entidad_expide', 150);
            $table->date('vigencia_hasta');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'activo', 'vigencia_hasta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_sanitario');
    }
};
