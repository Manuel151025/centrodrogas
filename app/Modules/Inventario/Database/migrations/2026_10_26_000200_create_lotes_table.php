<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lotes (doc 03 §6.5): una fila por cada entrada de un lote, con su proveedor,
 * su costo y su fecha de ingreso (ADR-12). Si el mismo número de lote llega en
 * dos facturas, son dos filas; un retiro por alerta sanitaria las bloquea todas.
 *
 * - Lo vendible no se guarda: es la suma de los lotes disponibles con la vida
 *   útil mínima de su producto (ADR-12, Consultas\LotesVendibles). Por eso el
 *   índice va por producto, estado y fecha.
 * - `drogueria_id`, que el doc 03 v2.3 no traía, con claves compuestas: un lote
 *   solo puede ser de un producto y de un proveedor de su misma droguería.
 * - CHECK cantidad_actual >= 0: la última barrera contra el stock negativo, por
 *   si algún camino se salta el bloqueo.
 * - `version` para el bloqueo optimista de las ediciones desde el panel.
 * - `motivo_bloqueo`, `bloqueado_at` y `bloqueado_por`: quién retiró el lote de
 *   la venta y por qué (alerta sanitaria, avería, cuarentena).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drogueria_id')->constrained('droguerias')->restrictOnDelete();
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('proveedor_id');
            $table->string('numero_lote', 50);
            $table->date('fecha_vencimiento');
            $table->unsignedInteger('cantidad_inicial');
            // Con signo a propósito: sin modo estricto, una columna unsigned
            // recorta un negativo a 0 en silencio y el CHECK no lo vería. Con
            // signo, el CHECK lo rechaza en cualquier modo.
            $table->integer('cantidad_actual');
            $table->decimal('costo_unitario', 12, 2);
            $table->unsignedInteger('version')->default(0);
            $table->date('fecha_ingreso');
            $table->string('estado', 20)->default('disponible');
            $table->text('motivo_bloqueo')->nullable();
            $table->timestamp('bloqueado_at')->nullable();
            $table->foreignId('bloqueado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['drogueria_id', 'producto_id', 'estado', 'fecha_vencimiento'], 'lotes_fefo_index');
            $table->index(['drogueria_id', 'numero_lote']);
            $table->unique(['drogueria_id', 'id']);
            // Para que un movimiento no pueda decir un producto distinto al de su lote.
            $table->unique(['drogueria_id', 'producto_id', 'id']);
            $table->foreign(['drogueria_id', 'producto_id'])->references(['drogueria_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['drogueria_id', 'proveedor_id'])->references(['drogueria_id', 'id'])->on('proveedores')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE lotes ADD CONSTRAINT lotes_cantidad_no_negativa CHECK (cantidad_actual >= 0)');
        DB::statement('ALTER TABLE lotes ADD CONSTRAINT lotes_cantidad_inicial_positiva CHECK (cantidad_inicial > 0)');
        // `agotado` y `cantidad_actual = 0` dicen lo mismo: que nunca se contradigan.
        DB::statement("ALTER TABLE lotes ADD CONSTRAINT lotes_agotado_sin_unidades CHECK (estado <> 'agotado' OR cantidad_actual = 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('lotes');
    }
};
