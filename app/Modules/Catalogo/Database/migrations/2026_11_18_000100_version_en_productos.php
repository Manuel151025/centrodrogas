<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Bloqueo optimista en productos (HU-04.4, regla 9): dos personas que cambian
 * el precio del mismo producto a la vez no se pisan; la segunda recibe un
 * aviso de conflicto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0)->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }
};
