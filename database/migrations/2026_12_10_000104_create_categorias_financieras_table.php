<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Categorías financieras con tipo de resultado y sección de flujo. Las de sistema no se desactivan.
     */
    public function up(): void
    {
        Schema::create('categorias_financieras', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('clave', 60)->unique();
            $table->string('tipo_resultado', 30)->index();
            $table->string('seccion_flujo', 20);
            $table->foreignId('padre_id')->nullable()->constrained('categorias_financieras')->restrictOnDelete();
            $table->boolean('activa')->default(true);
            $table->boolean('es_sistema')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categorias_financieras');
    }
};
