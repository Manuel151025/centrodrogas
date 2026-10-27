<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * El establecimiento (doc 03 §6.2). Es la tabla a la que apunta el
 * `drogueria_id` de todas las tablas de negocio (ADR-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('droguerias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('razon_social', 200);
            $table->string('nit', 20)->unique();
            $table->string('direccion', 255)->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('ciudad', 100)->nullable();
            $table->string('departamento', 100)->nullable();
            $table->string('url_verificacion_ets')->nullable();
            $table->string('concepto_sanitario_numero', 50)->nullable();
            $table->date('concepto_sanitario_vence')->nullable();
            $table->string('logo')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('droguerias');
    }
};
