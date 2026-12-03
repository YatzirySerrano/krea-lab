<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cantidades recibidas por línea de orden, con el costo real de adquisición.
     */
    public function up(): void
    {
        Schema::create('lineas_recepcion_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recepcion_compra_id')->constrained('recepciones_compra')->cascadeOnDelete();
            $table->foreignId('linea_orden_compra_id')->constrained('lineas_orden_compra')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4);
            $table->decimal('costo_unitario', 18, 6);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_recepcion_compra');
    }
};
