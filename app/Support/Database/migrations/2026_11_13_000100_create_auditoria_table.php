<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Bitácora de acciones sensibles (doc 03 §6.2, RF02-05, HU-00): tabla
 * INMUTABLE, igual que movimientos_inventario. Dos triggers hacen fallar
 * cualquier UPDATE o DELETE, también los escritos a mano. TRUNCATE no dispara
 * triggers: en producción el usuario de la aplicación no debe tener ese
 * privilegio sobre esta tabla (doc 07 #2).
 *
 * - `modelo` es un nombre corto y estable ("lote", "producto"), no el nombre
 *   de una clase PHP: una bitácora de años no puede depender de cómo se llame
 *   hoy una clase.
 * - `modelo_id` es texto: no todo lo auditable tiene id numérico.
 * - Guarda ids, nunca nombres, correos ni documentos: así la supresión de un
 *   usuario (anonimizar su fila en `users`) no deja copias de sus datos aquí.
 * - `user_id` es nulo cuando actúa el sistema (un job programado).
 * - `ip` mide 45 para caber una IPv6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('accion', 60);
            $table->string('modelo', 40);
            $table->string('modelo_id', 40);
            $table->json('antes_json')->nullable();
            $table->json('despues_json')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('correlation_id', 36);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['drogueria_id', 'modelo', 'modelo_id']);
            $table->index('created_at');
            $table->index('correlation_id');
        });

        DB::unprepared("
            CREATE TRIGGER auditoria_sin_update BEFORE UPDATE ON auditoria
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'auditoria es inmutable: no se modifica'
        ");
        DB::unprepared("
            CREATE TRIGGER auditoria_sin_delete BEFORE DELETE ON auditoria
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'auditoria es inmutable: no se borra'
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
    }
};
