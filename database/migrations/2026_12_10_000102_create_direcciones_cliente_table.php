<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Direcciones de entrega del cliente. Los pedidos copian la dirección (snapshot) al confirmarse.
     */
    public function up(): void
    {
        Schema::create('direcciones_cliente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('etiqueta', 60)->nullable();
            $table->string('destinatario', 160);
            $table->string('telefono', 30)->nullable();
            $table->string('calle', 200);
            $table->string('numero_exterior', 20);
            $table->string('numero_interior', 20)->nullable();
            $table->string('colonia', 120);
            $table->string('municipio', 120);
            $table->string('estado', 80);
            $table->string('codigo_postal', 5);
            $table->string('pais', 2)->default('MX');
            $table->string('referencias', 500)->nullable();
            $table->boolean('es_predeterminada')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('direcciones_cliente');
    }
};
