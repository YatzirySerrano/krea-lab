<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transferencias entre cuentas propias. Generan exactamente dos movimientos; no son ingreso ni gasto.
     */
    public function up(): void
    {
        Schema::create('transferencias_internas', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('cuenta_origen_id')->constrained('cuentas_financieras')->restrictOnDelete();
            $table->foreignId('cuenta_destino_id')->constrained('cuentas_financieras')->restrictOnDelete();
            $table->unsignedBigInteger('monto_centavos');
            $table->timestamp('fecha')->index();
            $table->string('motivo', 500)->nullable();
            $table->string('estado', 20)->default('procesada');
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('clave_idempotencia', 150)->unique();
            $table->foreignId('revierte_a_id')->nullable()->unique()->constrained('transferencias_internas')->restrictOnDelete();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelado_en')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('transferencias_internas');
        EsquemaFinanciero::protegerColumnas('transferencias_internas', ['cuenta_origen_id', 'cuenta_destino_id', 'monto_centavos', 'fecha', 'periodo_financiero_id', 'revierte_a_id']);
        EsquemaFinanciero::check('transferencias_internas', 'transferencias_internas_validas', 'monto_centavos > 0', ['monto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transferencias_internas');
    }
};
