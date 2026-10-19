<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Categorías de la tienda, por droguería (doc 03 §6.4).
 *
 * `navegable` es una decisión de vitrina, no de cumplimiento: R03 la decide el
 * motor producto por producto, así que un producto bajo fórmula no aparece en
 * una categoría aunque alguien la marque navegable. Nace en `false`.
 *
 * `slug` único por droguería: es la URL de la categoría.
 *
 * La categoría padre es de la misma droguería, y eso lo garantiza la base:
 * la clave foránea es compuesta, (drogueria_id, parent_id) → (drogueria_id, id).
 * La validación `exists:categorias,id` no aplica el global scope y aceptaría
 * el id de una categoría ajena. El UNIQUE(drogueria_id, id) existe solo para
 * que las claves compuestas tengan a qué apuntar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->string('slug', 120);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('icono', 50)->nullable();
            $table->boolean('navegable')->default(false);
            $table->boolean('activa')->default(true);
            $table->timestamps();

            $table->unique(['drogueria_id', 'slug']);
            $table->unique(['drogueria_id', 'id']);
            $table->foreign(['drogueria_id', 'parent_id'])->references(['drogueria_id', 'id'])->on('categorias')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorias');
    }
};
