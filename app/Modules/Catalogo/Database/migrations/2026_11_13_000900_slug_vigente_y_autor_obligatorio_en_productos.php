<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * HU-04.2, doc 07 #14 (doc 03 §6.4 pendientes 11 y 12).
 *
 * - El slug es único solo entre los productos vigentes: un producto borrado
 *   (borrado lógico) ya no le impide a uno nuevo llamarse igual. La base lo
 *   garantiza con una columna generada que vale el slug mientras el producto
 *   no esté borrado, y nulo cuando lo está; MySQL admite varios nulos en un
 *   índice único.
 * - `created_by` deja de admitir nulo: todo producto tiene quién lo creó.
 *   Si alguno no lo tiene, la migración se detiene y lo dice: no se inventa
 *   un autor.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sinAutor = DB::table('productos')->whereNull('created_by')->count();
        if ($sinAutor > 0) {
            throw new RuntimeException("Hay {$sinAutor} productos sin created_by. Asígnales quién los creó antes de migrar (en desarrollo: migrate:fresh --seed).");
        }

        Schema::table('productos', function (Blueprint $table) {
            $table->string('slug_vigente')->nullable()->storedAs('if(`deleted_at` is null, `slug`, null)')->after('slug');
            $table->unique(['drogueria_id', 'slug_vigente'], 'productos_slug_vigente_unico');
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique(['drogueria_id', 'slug']);
        });
    }

    public function down(): void
    {
        // Con la regla nueva, un borrado y un vigente pueden compartir slug, y
        // el índice viejo no se podría crear. MySQL no revierte el esquema: se
        // revisa antes de tocar nada.
        $repetidos = DB::table('productos')->select('drogueria_id', 'slug')->groupBy('drogueria_id', 'slug')->havingRaw('count(*) > 1')->count();
        if ($repetidos > 0) {
            throw new RuntimeException("Hay {$repetidos} slugs repetidos entre productos borrados y vigentes: renómbralos antes de revertir.");
        }

        Schema::table('productos', function (Blueprint $table) {
            $table->unique(['drogueria_id', 'slug']);
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique('productos_slug_vigente_unico');
            $table->dropColumn('slug_vigente');
            $table->unsignedBigInteger('created_by')->nullable()->change();
        });
    }
};
