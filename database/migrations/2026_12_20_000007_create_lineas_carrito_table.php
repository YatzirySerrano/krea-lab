<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Línea de carrito: variante, cantidad en piezas y respuestas de personalización (entrada cruda, revalidada con
     * `ValidarPersonalizacion` cada vez que se calcula el carrito). `huella_personalizacion` (sha256 de las respuestas
     * normalizadas) une líneas iguales.
     */
    public function up(): void
    {
        Schema::create('lineas_carrito', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carrito_id')->constrained('carritos')->cascadeOnDelete();
            $table->foreignId('variante_producto_id')->constrained('variantes_producto')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            $table->json('personalizacion')->nullable();
            $table->string('huella_personalizacion', 64);
            $table->timestamps();

            $table->unique(['carrito_id', 'variante_producto_id', 'huella_personalizacion'], 'lineas_carrito_variante_personalizacion_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_carrito');
    }
};
