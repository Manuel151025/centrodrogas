<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Un medicamento del maestro se activa una sola vez en cada droguería
 * (HU-04.1, criterio 5): dos productos para el mismo CUM tendrían precios y
 * lotes distintos para la misma caja. Lo garantiza la base, también ante dos
 * administradores que lo activan a la vez. Los productos no farmacéuticos
 * tienen el maestro nulo, y MySQL admite varios nulos en un índice único.
 * Incluye los borrados: activar de nuevo uno borrado lo restaura.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->unique(['drogueria_id', 'catalogo_maestro_id'], 'productos_un_maestro_por_drogueria');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique('productos_un_maestro_por_drogueria');
        });
    }
};
