<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liquidación de documentos con pagos. Sin sobreaplicación: el pago y el documento se bloquean con lockForUpdate.
     */
    public function up(): void
    {
        Schema::create('aplicaciones_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pago_id')->constrained('pagos')->restrictOnDelete();
            $table->foreignId('documento_saldo_id')->constrained('documentos_saldo')->restrictOnDelete();
            $table->unsignedBigInteger('monto_centavos');
            $table->timestamp('aplicado_en')->index();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('estado', 20)->default('activa');
            $table->foreignId('revierte_a_id')->nullable()->constrained('aplicaciones_pago')->restrictOnDelete();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('aplicaciones_pago');
        EsquemaFinanciero::protegerColumnas('aplicaciones_pago', ['pago_id', 'documento_saldo_id', 'monto_centavos', 'aplicado_en', 'periodo_financiero_id']);
        EsquemaFinanciero::check('aplicaciones_pago', 'aplicaciones_pago_monto_positivo', 'monto_centavos > 0', ['monto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('aplicaciones_pago');
    }
};
