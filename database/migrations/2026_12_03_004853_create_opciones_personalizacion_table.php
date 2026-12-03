<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campos de personalización definidos por producto. Precio y reglas se validan en el servidor.
     */
    public function up(): void
    {
        Schema::create('opciones_personalizacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->string('etiqueta', 120);
            $table->string('tipo', 20);
            $table->boolean('es_obligatoria')->default(false);
            $table->unsignedSmallInteger('max_caracteres')->nullable();
            $table->unsignedBigInteger('costo_adicional_centavos')->default(0);
            $table->unsignedSmallInteger('dias_adicionales')->default(0);
            $table->string('instrucciones', 500)->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opciones_personalizacion');
    }
};
