<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Zonas de cobertura de un método de envío por rangos de código postal (`rangos_codigo_postal`: lista de
     * `{desde, hasta}` de 5 dígitos). `cobertura_nacional` cubre cualquier código postal. Se evalúan por `prioridad`
     * ascendente; gana la primera zona activa que contiene el código postal.
     */
    public function up(): void
    {
        Schema::create('zonas_envio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('metodo_envio_id')->constrained('metodos_envio')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->boolean('cobertura_nacional')->default(false);
            $table->json('rangos_codigo_postal')->nullable();
            $table->unsignedSmallInteger('prioridad')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zonas_envio');
    }
};
