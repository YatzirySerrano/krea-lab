<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Todo lo que tiene existencias: materiales y variantes de producto con control de inventario.
     * Existencias, movimientos, compras y proveedores referencian esta tabla. `costo_promedio` es el costo
     * promedio ponderado vigente (DECIMAL 18,6), mantenido exclusivamente por los movimientos.
     */
    public function up(): void
    {
        Schema::create('articulos_inventario', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30)->index();
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('costo_promedio', 18, 6)->default(0);
            $table->decimal('stock_minimo', 14, 4)->nullable();
            $table->decimal('stock_maximo', 14, 4)->nullable();
            $table->boolean('permite_negativo')->default(false);
            $table->boolean('controla_lotes')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('articulos_inventario');
    }
};
