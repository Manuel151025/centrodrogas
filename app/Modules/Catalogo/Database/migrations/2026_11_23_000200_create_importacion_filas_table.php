<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lo que haría cada fila de una lista (HU-05.2), calculado en la cola antes
 * de confirmar: el resumen, la lista «Para revisar» y, después, la
 * importación (HU-05.3) y su reversión (HU-05.4) salen de aquí.
 *
 * - `accion`: crear | activar | actualizar | sin_cambios | revisar | omitida | error.
 *   Un medicamento solo es `activar` o `actualizar` si lo encontró el maestro
 *   (CUM o código aprendido); nunca por lo que diga una celda (riesgo S3-1).
 * - `valores` y `originales`: la fila ya interpretada y como venía, para no
 *   volver a leer el archivo al mostrarla.
 * - `precio_actual`: el del producto que ya existe, para decir cuántos
 *   precios suben y cuántos bajan antes de confirmar (S3-2).
 * - `parecidos`: los medicamentos del maestro a los que se parece una fila
 *   en revisión; HU-05.3 se los pasa como confirmados a la creación.
 * - Una fila por número de fila de la importación.
 * - `motivo`: por qué una fila está para revisar (se parece a medicamentos,
 *   trae una dosis, la lista dice que es un medicamento).
 * - `resuelto_por` y `resuelto_at`: quién resolvió una fila en revisión; la
 *   importación (HU-05.3) le atribuye a esa persona la confirmación de que no
 *   es un medicamento.
 *
 * `importaciones` gana el avance del análisis, qué hacer con los duplicados y
 * `analisis`, un número que cambia con cada análisis: un job de un análisis
 * anterior que siga vivo ya no guarda nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones', function (Blueprint $table) {
            // actualizar_precio | ignorar
            $table->string('duplicados', 20)->default('actualizar_precio')->after('mapeo');
            $table->unsignedInteger('filas_analizadas')->default(0)->after('duplicados');
            $table->string('error_analisis', 255)->nullable()->after('filas_analizadas');
            $table->unsignedInteger('analisis')->default(0)->after('error_analisis');
        });

        Schema::create('importacion_filas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('importacion_id')->constrained('importaciones')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->string('accion', 12);
            $table->json('valores');
            $table->json('originales');
            $table->json('errores')->nullable();
            $table->unsignedBigInteger('categoria_id')->nullable();
            $table->foreignId('catalogo_maestro_id')->nullable()->constrained('catalogo_maestro')->restrictOnDelete();
            $table->unsignedBigInteger('producto_id')->nullable();
            $table->decimal('precio_actual', 12, 2)->nullable();
            $table->json('parecidos')->nullable();
            $table->string('motivo', 255)->nullable();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resuelto_at')->nullable();
            $table->timestamps();

            $table->unique(['importacion_id', 'numero']);
            $table->index(['importacion_id', 'accion', 'numero']);
            $table->foreign(['drogueria_id', 'producto_id'])->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['drogueria_id', 'categoria_id'])->references(['drogueria_id', 'id'])->on('categorias')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importacion_filas');
        Schema::table('importaciones', function (Blueprint $table) {
            $table->dropColumn(['duplicados', 'filas_analizadas', 'error_analisis', 'analisis']);
        });
    }
};
