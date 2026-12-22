<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Versiones de receta: borrador → activa → retirada. Una versión activa, retirada o usada
     * (`primer_uso_en`, lo marca el bloque de producción) es inmutable.
     */
    public function up(): void
    {
        Schema::create('versiones_receta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receta_id')->constrained('recetas')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->string('estado', 20)->default('borrador')->index();
            $table->dateTime('vigente_desde')->nullable();
            $table->dateTime('retirada_en')->nullable();
            $table->dateTime('primer_uso_en')->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('activada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['receta_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('versiones_receta');
    }
};
