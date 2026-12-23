<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Origen de los descuentos por promoción de cada línea de venta (FINANCIAL_RULES §5.1: el importe vive en la
     * línea; esta tabla guarda de qué promoción salió, para análisis y para contar usos). Una fila por promoción y
     * línea. Al cancelar la venta pasa a `revertido`.
     */
    public function up(): void
    {
        Schema::create('aplicaciones_promocion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promocion_id')->constrained('promociones')->restrictOnDelete();
            $table->foreignId('cupon_id')->nullable()->constrained('cupones')->restrictOnDelete();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('linea_venta_id')->constrained('lineas_venta')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->unsignedBigInteger('descuento_centavos');
            $table->string('estado', 20)->default('aplicado');
            $table->timestamps();

            $table->unique(['promocion_id', 'linea_venta_id']);
            $table->index(['promocion_id', 'estado', 'cliente_id']);
        });

        EsquemaFinanciero::bloquearEliminacion('aplicaciones_promocion');
        EsquemaFinanciero::protegerColumnas('aplicaciones_promocion', ['promocion_id', 'cupon_id', 'venta_id', 'linea_venta_id', 'cliente_id', 'descuento_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('aplicaciones_promocion');
    }
};
