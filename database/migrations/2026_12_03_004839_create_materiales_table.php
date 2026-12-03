<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Materiales, insumos, empaques y refacciones. Sus existencias viven en `articulos_inventario`.
     */
    public function up(): void
    {
        Schema::create('materiales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_inventario_id')->unique()->constrained('articulos_inventario')->restrictOnDelete();
            $table->foreignId('categoria_material_id')->nullable()->constrained('categorias_materiales')->restrictOnDelete();
            $table->string('nombre', 150);
            $table->string('sku', 60)->unique();
            $table->string('marca', 100)->nullable();
            $table->string('color', 60)->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materiales');
    }
};
