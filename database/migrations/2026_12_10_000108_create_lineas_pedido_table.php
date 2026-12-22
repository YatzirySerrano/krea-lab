<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas del pedido con snapshot de nombre, SKU, precio, tasa de impuesto y costo estimado. Importes por línea con redondeo half-up (FINANCIAL_RULES §7).
     */
    public function up(): void
    {
        Schema::create('lineas_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('variante_producto_id')->nullable()->constrained('variantes_producto')->restrictOnDelete();
            $table->string('concepto', 30)->default('producto');
            $table->string('descripcion', 250);
            $table->string('sku', 60)->nullable();
            $table->decimal('cantidad', 14, 4);
            $table->decimal('cantidad_entregada', 14, 4)->default(0);
            $table->unsignedBigInteger('precio_lista_centavos');
            $table->boolean('precio_incluye_impuestos');
            $table->unsignedBigInteger('precio_unitario_centavos');
            $table->foreignId('impuesto_id')->nullable()->constrained('impuestos')->restrictOnDelete();
            $table->decimal('tasa_impuesto', 9, 6)->default(0);
            $table->unsignedBigInteger('descuento_linea_centavos')->default(0);
            $table->unsignedBigInteger('descuento_prorrateado_centavos')->default(0);
            $table->unsignedBigInteger('importe_bruto_centavos');
            $table->unsignedBigInteger('descuento_centavos');
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuesto_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->unsignedBigInteger('costo_unitario_estimado_centavos')->nullable();
            $table->unsignedBigInteger('cargo_personalizacion_centavos')->default(0);
            $table->json('personalizacion')->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        EsquemaFinanciero::check('lineas_pedido', 'lineas_pedido_cantidades', 'cantidad > 0 AND cantidad_entregada >= 0 AND cantidad_entregada <= cantidad', ['cantidad', 'cantidad_entregada']);
        EsquemaFinanciero::check('lineas_pedido', 'lineas_pedido_importes', 'subtotal_centavos + impuesto_centavos = total_centavos AND subtotal_centavos + descuento_centavos = importe_bruto_centavos', ['subtotal_centavos', 'impuesto_centavos', 'total_centavos', 'descuento_centavos', 'importe_bruto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_pedido');
    }
};
