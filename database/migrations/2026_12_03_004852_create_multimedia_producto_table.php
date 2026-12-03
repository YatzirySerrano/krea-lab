<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fotografías y videos. Archivos en el disco público (`productos/…`) o video externo por URL.
     */
    public function up(): void
    {
        Schema::create('multimedia_producto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('variante_producto_id')->nullable()->constrained('variantes_producto')->nullOnDelete();
            $table->string('tipo', 10);
            $table->string('ruta')->nullable();
            $table->string('url_externa', 500)->nullable();
            $table->string('texto_alternativo', 200)->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('es_principal')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('multimedia_producto');
    }
};
