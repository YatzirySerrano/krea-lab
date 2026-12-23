<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Configuración de la pasarela de pagos (docs/OPENPAY.md §9.2), una fila por pasarela y modo. Solo se admite el
     * modo `sandbox`: el sistema nunca opera en producción de Openpay en esta versión.
     *
     * `llave_privada` y `webhook_password` se guardan cifradas (cast `encrypted`) y jamás se envían al navegador.
     * Métodos, cuenta financiera de depósito y tiempos de reserva son decisiones del negocio capturadas en el ERP.
     */
    public function up(): void
    {
        Schema::create('configuraciones_pasarela', function (Blueprint $table) {
            $table->id();
            $table->string('pasarela', 20);
            $table->string('modo', 20)->default('sandbox');
            $table->string('merchant_id', 40)->nullable();
            $table->string('llave_publica', 80)->nullable();
            $table->text('llave_privada')->nullable();
            $table->string('webhook_usuario', 80)->nullable();
            $table->text('webhook_password')->nullable();
            $table->foreignId('cuenta_financiera_id')->nullable()->constrained('cuentas_financieras')->restrictOnDelete();
            $table->boolean('metodo_tarjeta')->default(false);
            $table->boolean('metodo_tienda')->default(false);
            $table->boolean('metodo_spei')->default(false);
            $table->boolean('usar_3ds')->default(false);
            $table->unsignedSmallInteger('minutos_reserva')->nullable();
            $table->unsignedSmallInteger('horas_vigencia_referencia')->nullable();
            $table->string('codigo_verificacion_webhook', 40)->nullable();
            $table->timestamp('verificacion_recibida_en')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['pasarela', 'modo']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('configuraciones_pasarela');
    }
};
