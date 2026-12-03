<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Productos dentro de colecciones, con orden propio.
     */
    public function up(): void
    {
        Schema::create('producto_coleccion', function (Blueprint $table) {
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('coleccion_id')->constrained('colecciones')->cascadeOnDelete();
            $table->unsignedInteger('orden')->default(0);

            $table->primary(['producto_id', 'coleccion_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('producto_coleccion');
    }
};
