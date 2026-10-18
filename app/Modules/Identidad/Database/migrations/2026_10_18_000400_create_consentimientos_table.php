<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Prueba de cada autorización que da un usuario (doc 03 §6.3, Ley 1581 de 2012).
 *
 * `version_documento` + `hash_texto` permiten reconstruir el texto exacto que
 * se aceptó y demostrar que no cambió después. Solo `revocado_at` puede
 * escribirse después de creada la fila.
 *
 * `restrictOnDelete`: la prueba de la autorización se conserva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consentimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('version_documento', 20);
            $table->char('hash_texto', 64);
            $table->timestamp('aceptado_at');
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('revocado_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consentimientos');
    }
};
