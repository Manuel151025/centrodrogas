<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Búsqueda tolerante a errores en el maestro (HU-03.3, RF03-05): un índice de
 * palabras propio. Cada presentación, con las palabras de su nombre comercial,
 * principio activo, concentración y laboratorio, normalizadas
 * (TextoDeBusqueda). Nunca el código ATC ni la vía: el grupo terapéutico dice
 * para qué sirve (R04), y el buscador busca productos, no síntomas.
 *
 * Por qué no FULLTEXT de MySQL: con n-gramas de dos letras, cualquier búsqueda
 * coincidía con 36.000 de las 37.000 presentaciones y ordenarlas por
 * relevancia tardaba hasta un segundo (medido con el maestro real). Además,
 * InnoDB no ve en un índice FULLTEXT lo que no está confirmado.
 *
 * Es un índice derivado: lo reconstruye IndiceDePalabras cuando cambia el
 * texto de una presentación. Si la presentación se borrara, sus palabras
 * se van con ella.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maestro_palabras', function (Blueprint $table) {
            $table->foreignId('catalogo_maestro_id')->constrained('catalogo_maestro')->cascadeOnDelete();
            $table->string('palabra', 60);
            // La palabra está en el nombre comercial: lo que se ve en la caja va primero.
            $table->boolean('en_nombre')->default(false);

            // Clave por presentación: la importación inserta en orden de id
            // (con la palabra primero, cada inserción caía en otra página y
            // la importación pasaba de 8 a 33 segundos). La búsqueda por
            // palabra usa el índice secundario, que ya lleva el id.
            $table->primary(['catalogo_maestro_id', 'palabra']);
            // Cubre la búsqueda: por palabra, primero las del nombre comercial, con el id.
            $table->index(['palabra', 'en_nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maestro_palabras');
    }
};
