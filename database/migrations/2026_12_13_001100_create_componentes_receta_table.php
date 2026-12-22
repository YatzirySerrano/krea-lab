<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Componentes por unidad producida. `merma_porcentaje` NULL = usa la tarifa general de merma.
     * El cascade con la versión solo aplica a borradores: la Action impide borrar versiones que no lo sean.
     */
    public function up(): void
    {
        Schema::create('componentes_receta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_receta_id')->constrained('versiones_receta')->cascadeOnDelete();
            $table->string('tipo', 20)->default('material');
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('merma_porcentaje', 9, 6)->nullable();
            $table->string('notas', 255)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('componentes_receta');
    }
};
