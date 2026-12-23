<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reservas de inventario. Cada fila aparta `cantidad` de una existencia (`existencias.cantidad_reservada`),
     * siempre a través de `ServicioInventario` con el artículo y la fila bloqueados. El dueño es un pedido de la
     * tienda (`pedido_id`) o una orden de producción liberada (`orden_produccion_id`): exactamente uno de los dos
     * (lo garantiza el servicio). Una reserva puede repartirse en varias filas (ubicaciones y lotes).
     *
     * `orden_produccion_id` no lleva llave foránea porque `ordenes_produccion` se crea en una migración posterior;
     * las órdenes nunca se borran y solo el servicio escribe la columna.
     *
     * Estados: `activa` (espera el pago hasta `vence_en`), `confirmada` (pago confirmado o material apartado por una
     * OP; sin vencimiento), `consumida` (la venta o el inicio de la OP descargó el inventario), `liberada`
     * (cancelación) y `expirada` (venció sin pago).
     */
    public function up(): void
    {
        Schema::create('reservas_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('existencia_id')->constrained('existencias')->restrictOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->restrictOnDelete();
            $table->unsignedBigInteger('orden_produccion_id')->nullable();
            $table->foreignId('linea_pedido_id')->nullable()->constrained('lineas_pedido')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4);
            $table->string('estado', 20)->default('activa');
            $table->timestamp('vence_en')->nullable();
            $table->timestamp('finalizada_en')->nullable();
            $table->string('motivo', 250)->nullable();
            $table->timestamps();

            $table->index(['estado', 'vence_en']);
            $table->index(['pedido_id', 'estado']);
            $table->index(['orden_produccion_id', 'estado']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservas_inventario');
    }
};
