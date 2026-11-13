<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Los principios activos de control especial (Resolución 1478 de 2006, Fondo
 * Nacional de Estupefacientes) que el regente mantiene en el panel (HU-03.2,
 * decisión del propietario): el INVIMA no los marca en su archivo.
 *
 * Es la lista nacional, así que es de todas las droguerías, como el maestro.
 * Sirve para advertir al regente al clasificar; no decide nada por sí sola.
 * `nombre` se guarda normalizado (mayúsculas, sin tildes) para compararlo con
 * el principio activo del INVIMA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principios_control_especial', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->foreignId('agregado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('principios_control_especial');
    }
};
