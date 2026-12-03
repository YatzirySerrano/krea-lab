<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Atributos que generan las variantes de un producto.
     */
    public function up(): void
    {
        Schema::create('atributo_producto', function (Blueprint $table) {
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('atributo_id')->constrained('atributos')->restrictOnDelete();
            $table->unsignedInteger('orden')->default(0);

            $table->primary(['producto_id', 'atributo_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('atributo_producto');
    }
};
