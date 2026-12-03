<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Opciones de las personalizaciones de selección (tipografías, colores, acabados…).
     */
    public function up(): void
    {
        Schema::create('valores_opcion_personalizacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opcion_personalizacion_id')->constrained('opciones_personalizacion')->cascadeOnDelete();
            $table->string('valor', 120);
            $table->string('color_hex', 7)->nullable();
            $table->unsignedBigInteger('costo_adicional_centavos')->default(0);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('valores_opcion_personalizacion');
    }
};
