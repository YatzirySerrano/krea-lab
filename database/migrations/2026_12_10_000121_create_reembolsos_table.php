<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reembolsos de un pago de entrada; Σ reembolsos ≤ monto del pago (FINANCIAL_RULES §5.3). Sustituye a `reembolsos_pago` de OPENPAY.md.
     * Conciliación con Openpay (OPENPAY.md §9.2): `intento_pago_id` del cobro y `id_reembolso_pasarela` (único).
     * Reembolso en la pasarela: nace `solicitado` (sin pago de salida) antes de la llamada externa, con la
     * `clave_idempotencia` de la solicitud; pasa a `procesado` al registrar su pago de salida o a `fallido`.
     */
    public function up(): void
    {
        Schema::create('reembolsos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pago_origen_id')->constrained('pagos')->restrictOnDelete();
            $table->foreignId('pago_salida_id')->nullable()->unique()->constrained('pagos')->restrictOnDelete();
            $table->foreignId('nota_credito_id')->nullable()->constrained('notas_credito')->restrictOnDelete();
            $table->foreignId('intento_pago_id')->nullable()->constrained('intentos_pago')->restrictOnDelete();
            $table->unsignedBigInteger('monto_centavos');
            $table->string('motivo', 20);
            $table->string('descripcion', 500)->nullable();
            $table->string('id_reembolso_pasarela', 64)->nullable()->unique();
            $table->string('estado', 20)->default('solicitado');
            $table->string('clave_idempotencia', 150)->nullable()->unique();
            $table->foreignId('autorizado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('reembolsos');
        EsquemaFinanciero::protegerColumnas('reembolsos', ['pago_origen_id', 'nota_credito_id', 'intento_pago_id', 'monto_centavos']);
        EsquemaFinanciero::check('reembolsos', 'reembolsos_monto_positivo', 'monto_centavos > 0', ['monto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reembolsos');
    }
};
