<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Artículos y cantidades solicitados. Dependientes puros de la solicitud (se reemplazan mientras es borrador).
     */
    public function up(): void
    {
        Schema::create('lineas_solicitud_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_compra_id')->constrained('solicitudes_compra')->cascadeOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('descripcion', 200);
            $table->decimal('cantidad', 14, 4);
            $table->string('notas', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_solicitud_compra');
    }
};
