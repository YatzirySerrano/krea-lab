<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Variantes vendibles. Precio en centavos (incluye o no impuestos según el producto).
     * `articulo_inventario_id` es nulo cuando la variante no controla existencias (bajo pedido, servicios).
     * `codigo_barras`: GTIN opcional (EAN-8, UPC-A, EAN-13 o GTIN-14) con dígito verificador válido, único.
     */
    public function up(): void
    {
        Schema::create('variantes_producto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('articulo_inventario_id')->nullable()->unique()->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('sku', 60)->unique();
            $table->string('codigo_barras', 14)->nullable()->unique();
            $table->string('nombre', 160)->nullable();
            $table->unsignedBigInteger('precio_centavos');
            $table->unsignedBigInteger('precio_comparacion_centavos')->nullable();
            $table->unsignedBigInteger('costo_estimado_centavos')->nullable();
            $table->decimal('peso_gramos', 10, 2)->nullable();
            $table->decimal('largo_mm', 10, 2)->nullable();
            $table->decimal('ancho_mm', 10, 2)->nullable();
            $table->decimal('alto_mm', 10, 2)->nullable();
            $table->boolean('es_predeterminada')->default(false);
            $table->boolean('activo')->default(true);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variantes_producto');
    }
};
