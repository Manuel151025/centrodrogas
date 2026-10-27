<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Productos de cada droguería (doc 03 §6.4): medicamentos enlazados al maestro
 * y productos no farmacéuticos, sin maestro.
 *
 * - Sin columnas de stock: el stock es de Inventario (ADR-11, propuesta).
 *   `stock`, `stock_reservado`, `stock_minimo`, `costo_promedio` y
 *   `ubicacion_fisica` se deciden allí, en el paso 5.
 * - La categoría es de la misma droguería, y eso lo garantiza la base con una
 *   clave compuesta (drogueria_id, categoria_id) → categorias(drogueria_id, id).
 * - `publicado` y `destacable` nacen en `false` y no son asignables en masa.
 *   Son decisiones de vitrina, no el veredicto de R01/R03: si el INVIMA
 *   reclasifica el maestro, el producto sigue marcado, así que lo que se
 *   muestra se recalcula con `condicion_venta` al leer.
 * - `created_by` admite nulo porque la factory del módulo no puede crear
 *   usuarios sin importar un modelo de Identidad; las acciones lo exigen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('catalogo_maestro_id')->nullable()->constrained('catalogo_maestro')->restrictOnDelete();
            $table->string('nombre');
            $table->string('slug');
            $table->unsignedBigInteger('categoria_id');
            $table->string('marca', 100)->nullable();
            $table->string('presentacion')->nullable();
            $table->decimal('precio', 12, 2);
            $table->decimal('precio_anterior', 12, 2)->nullable();
            $table->string('imagen_principal')->nullable();
            $table->boolean('publicado')->default(false);
            $table->boolean('permite_domicilio')->default(true);
            $table->boolean('destacable')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['drogueria_id', 'slug']);
            // Para que lotes y movimientos de Inventario apunten a un producto de su misma droguería.
            $table->unique(['drogueria_id', 'id']);
            $table->index(['drogueria_id', 'publicado', 'categoria_id']);
            $table->foreign(['drogueria_id', 'categoria_id'])->references(['drogueria_id', 'id'])->on('categorias')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
