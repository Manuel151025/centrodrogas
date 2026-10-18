<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Direcciones de entrega del cliente (doc 03 §6.3).
 *
 * `zona_domicilio_id` queda indexada pero sin clave foránea: `zonas_domicilio`
 * es del módulo Domicilios y todavía no existe. Se decide al construirlo.
 *
 * `cascadeOnDelete`: los pedidos guardan su propia copia de la dirección
 * (`direccion_snapshot_json`), así que borrar las direcciones de un usuario
 * no altera ningún pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direcciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('alias', 50)->nullable();
            $table->string('direccion', 255);
            $table->string('complemento', 255)->nullable();
            $table->string('barrio', 100)->nullable();
            $table->unsignedBigInteger('zona_domicilio_id')->nullable()->index();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('telefono_contacto', 20)->nullable();
            $table->text('indicaciones')->nullable();
            $table->boolean('es_principal')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direcciones');
    }
};
