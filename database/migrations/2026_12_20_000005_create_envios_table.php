<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Envío de un pedido de la tienda (uno por pedido). Copia el método, el costo cobrado y los plazos vigentes al
     * comprar; la dirección vive en `pedidos.direccion_entrega`. La guía y el estado se capturan en el ERP y se
     * muestran en el portal del cliente.
     */
    public function up(): void
    {
        Schema::create('envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->unique()->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('metodo_envio_id')->constrained('metodos_envio')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('nombre_metodo', 120);
            $table->unsignedBigInteger('costo_centavos')->default(0);
            $table->boolean('envio_gratis')->default(false);
            $table->unsignedSmallInteger('dias_entrega_minimo')->nullable();
            $table->unsignedSmallInteger('dias_entrega_maximo')->nullable();
            $table->string('estado', 30)->default('pendiente')->index();
            $table->string('paqueteria', 80)->nullable();
            $table->string('numero_guia', 80)->nullable();
            $table->string('url_rastreo', 500)->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->timestamp('entregado_en')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('envios');
    }
};
