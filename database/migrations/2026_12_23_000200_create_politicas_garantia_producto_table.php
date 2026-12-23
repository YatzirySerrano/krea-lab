<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vigencia de garantía específica de un producto; prevalece sobre la política general.
     */
    public function up(): void
    {
        Schema::create('politicas_garantia_producto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->unique()->constrained('productos')->restrictOnDelete();
            $table->unsignedSmallInteger('dias_vigencia');
            $table->string('cobertura', 500)->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('politicas_garantia_producto');
    }
};
