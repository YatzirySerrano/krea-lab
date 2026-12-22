<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas reconocidas (lo entregado). `importe_bruto_centavos` = base antes de descuentos.
     */
    public function up(): void
    {
        Schema::create('lineas_venta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('linea_pedido_id')->nullable()->constrained('lineas_pedido')->restrictOnDelete();
            $table->foreignId('variante_producto_id')->nullable()->constrained('variantes_producto')->restrictOnDelete();
            $table->string('concepto', 30);
            $table->string('descripcion', 250);
            $table->string('sku', 60)->nullable();
            $table->decimal('cantidad', 14, 4);
            $table->unsignedBigInteger('precio_unitario_centavos');
            $table->foreignId('impuesto_id')->nullable()->constrained('impuestos')->restrictOnDelete();
            $table->decimal('tasa_impuesto', 9, 6)->default(0);
            $table->unsignedBigInteger('importe_bruto_centavos');
            $table->unsignedBigInteger('descuento_centavos');
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuesto_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->unsignedBigInteger('costo_unitario_estimado_centavos')->nullable();
            $table->timestamps();
        });

        EsquemaFinanciero::soloInsercion('lineas_venta');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_venta');
    }
};
