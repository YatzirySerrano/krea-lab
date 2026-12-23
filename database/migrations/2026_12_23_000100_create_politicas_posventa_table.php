<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Política de posventa administrada en el ERP (una sola fila). Todo campo vacío significa «pendiente de
     * configurar»: el portal no acepta devoluciones sin ventana, no hay garantía sin vigencia y no se inventan plazos.
     */
    public function up(): void
    {
        Schema::create('politicas_posventa', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('dias_ventana_devolucion')->nullable();
            $table->string('regla_personalizados', 20)->nullable();
            $table->unsignedSmallInteger('dias_garantia')->nullable();
            $table->unsignedSmallInteger('dias_vigencia_cotizacion')->nullable();
            $table->text('politica_devoluciones')->nullable();
            $table->text('politica_garantias')->nullable();
            $table->text('condiciones_cotizacion')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('politicas_posventa');
    }
};
