<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Intentos de cobro en pasarela (docs/OPENPAY.md §9.2). Solo esquema: la integración vive en el bloque de Openpay.
     */
    public function up(): void
    {
        Schema::create('intentos_pago', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->string('pasarela', 20);
            $table->string('metodo', 20);
            $table->string('orden_id_pasarela', 64)->unique();
            $table->string('id_cargo_pasarela', 64)->nullable()->unique();
            $table->string('estado', 30)->default('pendiente')->index();
            $table->unsignedBigInteger('monto_centavos');
            $table->string('moneda', 3)->default('MXN');
            $table->boolean('usa_3ds')->default(false);
            $table->string('url_redireccion_3ds', 500)->nullable();
            $table->json('referencia_pago')->nullable();
            $table->timestamp('vence_en')->nullable();
            $table->string('codigo_error', 20)->nullable();
            $table->string('id_peticion_pasarela', 64)->nullable();
            $table->string('ip_cliente', 45)->nullable();
            $table->timestamp('confirmado_en')->nullable();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('intentos_pago');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('intentos_pago');
    }
};
