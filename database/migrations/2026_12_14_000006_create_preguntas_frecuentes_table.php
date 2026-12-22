<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preguntas frecuentes en texto plano (nunca HTML), agrupables por categoría.
     */
    public function up(): void
    {
        Schema::create('preguntas_frecuentes', function (Blueprint $table) {
            $table->id();
            $table->string('pregunta', 300);
            $table->text('respuesta');
            $table->string('categoria', 80)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('publicada')->default(false);
            $table->timestamps();

            $table->index(['publicada', 'categoria', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preguntas_frecuentes');
    }
};
