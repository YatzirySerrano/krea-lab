<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reservas de inventario de pedidos de la tienda. Cada fila aparta `cantidad` de una existencia
     * (`existencias.cantidad_reservada`), siempre a través de `ServicioInventario` con la fila bloqueada.
     *
     * Estados: `activa` (espera el pago hasta `vence_en`), `confirmada` (pago confirmado; sin vencimiento),
     * `consumida` (la venta descargó el inventario), `liberada` (cancelación) y `expirada` (venció sin pago).
     */
    public function up(): void
    {
        Schema::create('reservas_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('existencia_id')->constrained('existencias')->restrictOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('linea_pedido_id')->nullable()->constrained('lineas_pedido')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4);
            $table->string('estado', 20)->default('activa');
            $table->timestamp('vence_en')->nullable();
            $table->timestamp('finalizada_en')->nullable();
            $table->string('motivo', 250)->nullable();
            $table->timestamps();

            $table->index(['estado', 'vence_en']);
            $table->index(['pedido_id', 'estado']);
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
