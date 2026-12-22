<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Precios ofertados por línea (centavos por unidad, DECIMAL 18,6) con impuesto copiado al momento de registrar.
     */
    public function up(): void
    {
        Schema::create('lineas_cotizacion_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_proveedor_id')->constrained('cotizaciones_proveedor')->cascadeOnDelete();
            $table->foreignId('linea_solicitud_compra_id')->nullable()->constrained('lineas_solicitud_compra')->restrictOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('descripcion', 200);
            $table->decimal('cantidad', 14, 4);
            $table->decimal('costo_unitario', 18, 6);
            $table->foreignId('impuesto_id')->nullable()->constrained('impuestos')->restrictOnDelete();
            $table->decimal('tasa_impuesto', 9, 6)->default(0);
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuestos_centavos');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_cotizacion_proveedor');
    }
};
