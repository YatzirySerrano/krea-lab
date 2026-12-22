<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Libro de cada cuenta. Solo lo crean las Actions de pagos y transferencias. Un pago = un movimiento; una transferencia = dos (único por origen y tipo). Solo `conciliado_en` y `referencia_bancaria` pueden cambiar.
     */
    public function up(): void
    {
        Schema::create('movimientos_financieros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuenta_financiera_id')->constrained('cuentas_financieras')->restrictOnDelete();
            $table->string('tipo', 10);
            $table->unsignedBigInteger('monto_centavos');
            $table->timestamp('fecha_movimiento')->index();
            $table->morphs('origen');
            $table->foreignId('categoria_financiera_id')->constrained('categorias_financieras')->restrictOnDelete();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->timestamp('conciliado_en')->nullable();
            $table->string('referencia_bancaria', 120)->nullable();
            $table->foreignId('revierte_a_id')->nullable()->unique()->constrained('movimientos_financieros')->restrictOnDelete();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['origen_type', 'origen_id', 'tipo'], 'movimientos_financieros_origen_unique');
            $table->index(['cuenta_financiera_id', 'fecha_movimiento'], 'movimientos_financieros_libro_index');
        });

        EsquemaFinanciero::bloquearEliminacion('movimientos_financieros');
        EsquemaFinanciero::protegerColumnas('movimientos_financieros', ['cuenta_financiera_id', 'tipo', 'monto_centavos', 'fecha_movimiento', 'origen_type', 'origen_id', 'categoria_financiera_id', 'periodo_financiero_id', 'revierte_a_id', 'created_at']);
        EsquemaFinanciero::check('movimientos_financieros', 'movimientos_financieros_monto_positivo', 'monto_centavos > 0', ['monto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movimientos_financieros');
    }
};
