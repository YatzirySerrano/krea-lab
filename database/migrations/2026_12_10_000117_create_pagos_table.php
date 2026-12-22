<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cobros y pagos de dinero. `clave_idempotencia` única: un reintento o webhook duplicado nunca crea dos pagos.
     */
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->uuid('uuid')->unique();
            $table->string('direccion', 10);
            $table->string('tipo', 30)->index();
            $table->foreignId('cuenta_financiera_id')->constrained('cuentas_financieras')->restrictOnDelete();
            $table->string('metodo', 20);
            $table->unsignedBigInteger('monto_centavos');
            $table->unsignedBigInteger('saldo_no_aplicado_centavos');
            $table->timestamp('fecha_pago')->index();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->restrictOnDelete();
            $table->nullableMorphs('contraparte');
            $table->foreignId('intento_pago_id')->nullable()->unique()->constrained('intentos_pago')->restrictOnDelete();
            $table->foreignId('categoria_financiera_id')->constrained('categorias_financieras')->restrictOnDelete();
            $table->string('referencia', 120)->nullable();
            $table->string('notas', 500)->nullable();
            $table->string('clave_idempotencia', 150)->unique();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('estado', 20)->default('registrado');
            $table->foreignId('revierte_a_id')->nullable()->unique()->constrained('pagos')->restrictOnDelete();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelado_en')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('pagos');
        EsquemaFinanciero::protegerColumnas('pagos', ['direccion', 'tipo', 'cuenta_financiera_id', 'monto_centavos', 'fecha_pago', 'periodo_financiero_id', 'categoria_financiera_id', 'clave_idempotencia', 'revierte_a_id']);
        EsquemaFinanciero::check('pagos', 'pagos_montos_validos', 'monto_centavos > 0 AND saldo_no_aplicado_centavos <= monto_centavos', ['monto_centavos', 'saldo_no_aplicado_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
