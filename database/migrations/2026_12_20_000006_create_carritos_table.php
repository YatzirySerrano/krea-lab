<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Carrito de compra. De invitado (identificado por `uuid` en una cookie cifrada) o de un usuario autenticado
     * (a lo sumo uno `activo` por usuario, garantizado por `GestionarCarrito`). Al iniciar sesión el carrito de
     * invitado se fusiona y queda `fusionado`; al crear el pedido queda `convertido` con `pedido_id`.
     * No guarda precios: los importes se recalculan siempre en el servidor. `codigo_cupon` es el código capturado
     * (normalizado); su validez y su descuento se evalúan en cada cálculo con el motor de promociones.
     */
    public function up(): void
    {
        Schema::create('carritos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('activo');
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->restrictOnDelete();
            $table->string('codigo_cupon', 40)->nullable();
            $table->timestamp('ultima_actividad_en')->nullable();
            $table->timestamps();

            $table->index(['usuario_id', 'estado']);
            $table->index(['estado', 'ultima_actividad_en']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('carritos');
    }
};
