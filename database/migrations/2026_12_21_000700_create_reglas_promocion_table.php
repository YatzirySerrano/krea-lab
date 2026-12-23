<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Objetivos de una promoción con alcance por productos, categorías o colecciones (`tipo_objetivo` + `objetivo_id`).
     */
    public function up(): void
    {
        Schema::create('reglas_promocion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promocion_id')->constrained('promociones')->cascadeOnDelete();
            $table->string('tipo_objetivo', 20);
            $table->unsignedBigInteger('objetivo_id');
            $table->timestamps();

            $table->unique(['promocion_id', 'tipo_objetivo', 'objetivo_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reglas_promocion');
    }
};
