<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lotes de un artículo que controla lotes (trazabilidad de color, calidad y caducidad; no se valúa por lote).
     */
    public function up(): void
    {
        Schema::create('lotes_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('codigo', 60);
            $table->date('fecha_fabricacion')->nullable();
            $table->date('fecha_caducidad')->nullable()->index();
            $table->string('notas', 500)->nullable();
            $table->timestamps();

            $table->unique(['articulo_inventario_id', 'codigo']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lotes_inventario');
    }
};
