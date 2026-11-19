<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * La actualización mensual del maestro (HU-03.5, RF03-06).
 *
 * - `catalogo_maestro.ausente_desde`: una presentación que deja de figurar en
 *   el listado de vigentes del INVIMA no se borra (la usan productos, actas y
 *   movimientos): se marca desde cuándo falta. Si vuelve a figurar, se limpia.
 * - `avisos_invima`: lo que el regente tiene que saber de sus productos cuando
 *   el INVIMA cambia el estado de su registro o el producto deja de figurar.
 *   Uno por producto y por cambio, en la droguería del producto (el maestro
 *   es de todas, los productos no). El regente lo marca como visto; no se
 *   borra. Un aviso de ausencia se da por resuelto si la presentación vuelve
 *   a figurar antes de que lo vea.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->date('ausente_desde')->nullable()->after('estado_cum');
        });

        Schema::create('avisos_invima', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('catalogo_maestro_id')->constrained('catalogo_maestro')->restrictOnDelete();
            $table->unsignedBigInteger('producto_id');
            // estado_cambiado | ausente
            $table->string('tipo', 20);
            $table->json('antes_json')->nullable();
            $table->json('despues_json')->nullable();
            $table->foreignId('visto_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('visto_at')->nullable();
            // Se resolvió solo: la presentación volvió a figurar antes de que el regente lo viera.
            $table->timestamp('resuelto_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['drogueria_id', 'visto_at']);
            $table->foreign(['drogueria_id', 'producto_id'])->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos_invima');
        Schema::table('catalogo_maestro', function (Blueprint $table) {
            $table->dropColumn('ausente_desde');
        });
    }
};
