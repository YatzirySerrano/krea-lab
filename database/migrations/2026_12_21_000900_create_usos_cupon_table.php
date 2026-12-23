<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada uso de un cupón en una venta de mostrador (`venta_id`) o en un pedido de la tienda en línea (`pedido_id`;
     * exactamente uno de los dos), registrado en la misma transacción. En línea nace `reservado` al crear el pedido
     * (cuenta para el límite), pasa a `aplicado` en la transacción que confirma el pago y a `revertido` si el pedido
     * se cancela o vence sin pago. Al cancelar la venta el uso pasa a `revertido` (libera el límite) sin borrarse.
     * Idempotente por `clave_idempotencia`.
     */
    public function up(): void
    {
        Schema::create('usos_cupon', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cupon_id')->constrained('cupones')->restrictOnDelete();
            $table->foreignId('promocion_id')->constrained('promociones')->restrictOnDelete();
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->restrictOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->unsignedBigInteger('descuento_centavos');
            $table->string('estado', 20)->default('aplicado');
            $table->string('clave_idempotencia', 150)->unique();
            $table->timestamps();

            $table->unique(['cupon_id', 'venta_id']);
            $table->unique(['cupon_id', 'pedido_id']);
            $table->index(['cupon_id', 'estado', 'cliente_id']);
        });

        EsquemaFinanciero::bloquearEliminacion('usos_cupon');
        EsquemaFinanciero::protegerColumnas('usos_cupon', ['cupon_id', 'promocion_id', 'venta_id', 'pedido_id', 'cliente_id', 'descuento_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usos_cupon');
    }
};
