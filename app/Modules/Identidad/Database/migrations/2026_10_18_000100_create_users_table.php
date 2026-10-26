<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Usuarios (doc 03 §6.3): clientes y personal en la misma tabla.
 *
 * - `drogueria_id` nulo = cliente. El personal pertenece a una droguería.
 * - Documento opcional al registrarse (RF01-01): obligatorio solo antes de
 *   comprar bajo fórmula, y eso lo exige el flujo de compra, no la tabla.
 * - `telefono` único porque se inicia sesión con correo o con celular (RF01-03).
 * - `numero_documento` va cifrado (por eso `text`) y se busca por
 *   `numero_documento_hash`, un HMAC con clave propia: única, así que un
 *   documento no abre dos cuentas, y nula mientras no haya documento.
 * - `mayoria_edad_declarada_at`: cuándo declaró el cliente ser mayor de edad.
 * - Sin borrado físico (RF02-06): se desactiva con `activo` y queda `deleted_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->nullable()->constrained('droguerias')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->string('apellidos', 100);
            $table->string('tipo_documento', 30)->nullable();
            $table->text('numero_documento')->nullable();
            $table->char('numero_documento_hash', 64)->nullable()->unique();
            $table->string('email')->unique();
            $table->string('telefono', 20)->nullable()->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('telefono_verificado_at')->nullable();
            $table->timestamp('mayoria_edad_declarada_at')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamp('ultimo_acceso_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
