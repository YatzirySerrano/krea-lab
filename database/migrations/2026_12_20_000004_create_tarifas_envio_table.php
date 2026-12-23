<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tarifas de una zona. Una tarifa aplica si el pedido cumple todos sus límites capturados: peso total en gramos
     * (`peso_minimo_gramos` ≤ peso < `peso_maximo_gramos`) e importe de productos con impuestos
     * (`importe_minimo_centavos` ≤ importe < `importe_maximo_centavos`). Límite vacío = sin límite. Si aplican
     * varias, se cobra la de menor costo. Plazos de entrega solo si el negocio los captura.
     */
    public function up(): void
    {
        Schema::create('tarifas_envio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zona_envio_id')->constrained('zonas_envio')->restrictOnDelete();
            $table->decimal('peso_minimo_gramos', 14, 4)->nullable();
            $table->decimal('peso_maximo_gramos', 14, 4)->nullable();
            $table->unsignedBigInteger('importe_minimo_centavos')->nullable();
            $table->unsignedBigInteger('importe_maximo_centavos')->nullable();
            $table->unsignedBigInteger('costo_centavos');
            $table->unsignedSmallInteger('dias_entrega_minimo')->nullable();
            $table->unsignedSmallInteger('dias_entrega_maximo')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tarifas_envio');
    }
};
