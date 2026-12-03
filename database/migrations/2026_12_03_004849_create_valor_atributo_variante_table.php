<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Combinación de valores de atributo que identifica a cada variante.
     */
    public function up(): void
    {
        Schema::create('valor_atributo_variante', function (Blueprint $table) {
            $table->foreignId('variante_producto_id')->constrained('variantes_producto')->cascadeOnDelete();
            $table->foreignId('valor_atributo_id')->constrained('valores_atributo')->restrictOnDelete();

            $table->primary(['variante_producto_id', 'valor_atributo_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('valor_atributo_variante');
    }
};
