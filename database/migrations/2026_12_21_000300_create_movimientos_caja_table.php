<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Entradas y salidas de efectivo de una sesión con su motivo, y diferencias de apertura y corte. Cada fila apunta
     * al hecho financiero que la respalda (transferencia interna, pago o documento por pagar). Solo inserción:
     * una corrección es otro movimiento.
     */
    public function up(): void
    {
        Schema::create('movimientos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja')->restrictOnDelete();
            $table->string('tipo', 30)->index();
            $table->unsignedBigInteger('monto_centavos');
            $table->string('motivo', 300);
            $table->foreignId('cuenta_contraparte_id')->nullable()->constrained('cuentas_financieras')->restrictOnDelete();
            $table->foreignId('transferencia_interna_id')->nullable()->constrained('transferencias_internas')->restrictOnDelete();
            $table->foreignId('pago_id')->nullable()->constrained('pagos')->restrictOnDelete();
            $table->foreignId('documento_saldo_id')->nullable()->constrained('documentos_saldo')->restrictOnDelete();
            $table->string('clave_idempotencia', 150)->unique();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::soloInsercion('movimientos_caja');
        EsquemaFinanciero::check('movimientos_caja', 'movimientos_caja_monto_positivo', 'monto_centavos > 0', ['monto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movimientos_caja');
    }
};
