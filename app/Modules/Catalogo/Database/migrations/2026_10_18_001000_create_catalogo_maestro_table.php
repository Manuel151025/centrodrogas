<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Maestro de medicamentos con los datos públicos del INVIMA (doc 03 §6.4,
 * RF03-01). Compartido por todas las droguerías: no lleva `drogueria_id`.
 *
 * - `condicion_venta` es obligatoria (RF03-02): gobierna R01, R02 y R03.
 * - `requiere_cadena_frio` no tiene valor por defecto: quien carga el maestro
 *   decide, porque un `false` por omisión mandaría a domicilio una insulina (R10).
 * - `codigo_atc` es interno: el grupo terapéutico dice para qué sirve el
 *   medicamento, así que nunca se publica ni se usa para navegar o buscar (R04).
 * - Sin borrado: lo que le pase al registro lo dice `estado_registro`, y los
 *   productos que lo usan impiden borrarlo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_maestro', function (Blueprint $table) {
            $table->id();
            $table->string('cum', 30)->unique();
            $table->string('registro_sanitario', 50);
            $table->string('expediente_invima', 30)->nullable();
            $table->string('nombre_comercial');
            $table->string('principio_activo');
            $table->string('concentracion', 100)->nullable();
            $table->string('unidad_medida', 50)->nullable();
            $table->string('forma_farmaceutica', 100)->nullable();
            $table->string('via_administracion', 100)->nullable();
            $table->string('presentacion_comercial', 500)->nullable();
            $table->string('laboratorio')->nullable();
            $table->string('titular_registro')->nullable();
            $table->string('condicion_venta', 30);
            $table->string('codigo_atc', 10)->nullable();
            $table->boolean('requiere_cadena_frio');
            $table->decimal('precio_maximo_regulado', 12, 2)->nullable();
            $table->string('estado_registro', 50)->nullable();
            $table->date('vence_registro')->nullable();
            $table->timestamps();

            $table->index('principio_activo');
            $table->index('nombre_comercial');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo_maestro');
    }
};
