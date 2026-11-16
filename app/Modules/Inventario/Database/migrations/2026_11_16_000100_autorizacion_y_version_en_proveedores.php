<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * HU-04.3a: el regente marca qué proveedores verificó que están autorizados
 * (Res. 1403 de 2007), y el administrador los edita con bloqueo optimista.
 *
 * - `autorizado_at`, `autorizado_por` y `autorizacion_soporte` van juntos: o
 *   los tres, o ninguno (CHECK). `autorizacion_vence` es opcional (el
 *   documento puede no decir hasta cuándo vale), pero solo con autorización.
 * - `version` para que dos ediciones a la vez no se pisen (regla 9).
 * - Los datos de contacto ya existían: son de una persona (Ley 1581) y nunca
 *   entran a la bitácora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proveedores', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0)->after('activo');
            $table->timestamp('autorizado_at')->nullable()->after('version');
            $table->foreignId('autorizado_por')->nullable()->after('autorizado_at')->constrained('users')->restrictOnDelete();
            $table->string('autorizacion_soporte')->nullable()->after('autorizado_por');
            $table->date('autorizacion_vence')->nullable()->after('autorizacion_soporte');
        });

        DB::statement('ALTER TABLE proveedores ADD CONSTRAINT proveedores_autorizacion_completa CHECK (
            (autorizado_at IS NULL AND autorizado_por IS NULL AND autorizacion_soporte IS NULL AND autorizacion_vence IS NULL)
            OR (autorizado_at IS NOT NULL AND autorizado_por IS NOT NULL AND autorizacion_soporte IS NOT NULL)
        )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE proveedores DROP CHECK proveedores_autorizacion_completa');

        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('autorizado_por');
            $table->dropColumn(['version', 'autorizado_at', 'autorizacion_soporte', 'autorizacion_vence']);
        });
    }
};
