<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Una lista de productos subida para importar (M05, HU-05.1).
 *
 * - El archivo queda en disco privado (`storage/app/private/importaciones`),
 *   con nombre aleatorio; `archivo_nombre` es solo el que tenía en el equipo de
 *   quien lo subió, para mostrarlo. `archivo_huella` (SHA-256) dice si se sube
 *   dos veces el mismo archivo.
 * - El mapeo (qué columna es qué dato) se guarda al pedir la vista previa,
 *   para que la importación (HU-05.3) lea lo mismo que se vio.
 * - Un borrador o una importación cancelada no guardan el archivo: se borra al
 *   cancelar, y un borrador olvidado se cancela solo al día siguiente
 *   (`catalogo:limpiar-importaciones`).
 * - Un CSV se guarda ya convertido a UTF-8; `archivo_huella` es la del archivo
 *   tal como llegó.
 * - La categoría por defecto, para las filas que no traen la suya, es de la
 *   misma droguería: clave compuesta, como en productos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('importaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('archivo_nombre', 255);
            // null cuando el archivo ya se borró (cancelada, o terminada en HU-05.3)
            $table->string('archivo_ruta', 255)->nullable();
            $table->char('archivo_huella', 64);
            // xlsx | csv
            $table->string('formato', 4);
            // las hojas del libro, leídas al subirlo; un CSV tiene una, «CSV»
            $table->json('hojas');
            $table->string('hoja', 100)->nullable();
            $table->unsignedSmallInteger('fila_encabezados')->default(1);
            $table->unsignedBigInteger('categoria_id')->nullable();
            $table->json('mapeo')->nullable();
            // borrador | cancelada (HU-05.1); los demás estados llegan con HU-05.3 y HU-05.4
            $table->string('estado', 15)->default('borrador');
            $table->timestamps();

            // la limpieza diaria busca los borradores sin tocar desde ayer
            $table->index(['drogueria_id', 'estado', 'updated_at']);
            $table->index(['drogueria_id', 'archivo_huella']);
            $table->foreign(['drogueria_id', 'categoria_id'])->references(['drogueria_id', 'id'])->on('categorias')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importaciones');
    }
};
