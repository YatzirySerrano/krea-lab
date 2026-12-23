<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas de una versión de cotización, calculadas con `CalcularImportesPedido` (mismas columnas que
     * `lineas_pedido`). Solo se reemplazan mientras la versión está en borrador. `costo_estandar_centavos` es el
     * costo del renglón completo (receta o costo estimado de la variante) y solo se muestra con permiso de costos.
     */
    public function up(): void
    {
        Schema::create('lineas_cotizacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_id')->constrained('cotizaciones')->restrictOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->foreignId('variante_producto_id')->nullable()->constrained('variantes_producto')->restrictOnDelete();
            $table->string('concepto', 30);
            $table->string('descripcion', 250);
            $table->string('sku', 60)->nullable();
            $table->decimal('cantidad', 14, 4);
            $table->unsignedBigInteger('precio_lista_centavos');
            $table->boolean('precio_incluye_impuestos');
            $table->unsignedBigInteger('precio_unitario_centavos');
            $table->foreignId('impuesto_id')->nullable()->constrained('impuestos')->restrictOnDelete();
            $table->decimal('tasa_impuesto', 18, 6);
            $table->unsignedBigInteger('descuento_linea_centavos')->default(0);
            $table->unsignedBigInteger('descuento_prorrateado_centavos')->default(0);
            $table->unsignedBigInteger('importe_bruto_centavos');
            $table->unsignedBigInteger('descuento_centavos');
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuesto_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->unsignedBigInteger('cargo_personalizacion_centavos')->default(0);
            $table->json('personalizacion')->nullable();
            $table->json('respuestas_personalizacion')->nullable();
            $table->unsignedBigInteger('costo_estandar_centavos')->nullable();
            $table->string('fuente_costo', 20)->nullable();
            $table->timestamps();

            $table->index(['cotizacion_id', 'orden']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_cotizacion');
    }
};
