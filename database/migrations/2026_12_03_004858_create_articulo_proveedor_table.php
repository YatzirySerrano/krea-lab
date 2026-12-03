<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Qué proveedores surten cada artículo y su último costo pactado. El historial real sale de las recepciones.
     */
    public function up(): void
    {
        Schema::create('articulo_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('sku_proveedor', 80)->nullable();
            $table->decimal('costo_referencia', 18, 6)->nullable();
            $table->unsignedSmallInteger('dias_entrega')->nullable();
            $table->boolean('es_preferido')->default(false);
            $table->timestamps();

            $table->unique(['articulo_inventario_id', 'proveedor_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('articulo_proveedor');
    }
};
