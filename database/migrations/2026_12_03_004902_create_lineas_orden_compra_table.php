<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas de la orden. `impuesto_id` identifica el impuesto elegido; `tasa_impuesto` es la copia histórica de su tasa al capturar.
     */
    public function up(): void
    {
        Schema::create('lineas_orden_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_compra_id')->constrained('ordenes_compra')->cascadeOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('descripcion', 200);
            $table->decimal('cantidad', 14, 4);
            $table->decimal('cantidad_recibida', 14, 4)->default(0);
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
        Schema::dropIfExists('lineas_orden_compra');
    }
};
