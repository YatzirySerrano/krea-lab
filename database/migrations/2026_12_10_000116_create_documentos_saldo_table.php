<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Documento-saldo único para CxC, CxP y préstamos (FINANCIAL_RULES §13). Importes inmutables; solo cambian estado y saldo.
     */
    public function up(): void
    {
        Schema::create('documentos_saldo', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->string('naturaleza', 20);
            $table->nullableMorphs('origen');
            $table->nullableMorphs('contraparte');
            $table->foreignId('categoria_financiera_id')->constrained('categorias_financieras')->restrictOnDelete();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('concepto', 250);
            $table->string('referencia_externa', 60)->nullable();
            $table->timestamp('fecha_documento')->index();
            $table->date('fecha_vencimiento')->nullable();
            $table->bigInteger('subtotal_centavos');
            $table->bigInteger('impuesto_centavos');
            $table->bigInteger('total_centavos');
            $table->bigInteger('saldo_centavos');
            $table->string('estado', 20);
            $table->string('clave_idempotencia', 150)->nullable()->unique();
            $table->foreignId('revierte_a_id')->nullable()->constrained('documentos_saldo')->restrictOnDelete();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelado_en')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['naturaleza', 'estado', 'fecha_vencimiento'], 'documentos_saldo_antiguedad_index');
        });

        EsquemaFinanciero::bloquearEliminacion('documentos_saldo');
        EsquemaFinanciero::protegerColumnas('documentos_saldo', ['naturaleza', 'subtotal_centavos', 'impuesto_centavos', 'total_centavos', 'fecha_documento', 'categoria_financiera_id', 'periodo_financiero_id', 'origen_type', 'origen_id', 'revierte_a_id']);
        EsquemaFinanciero::check('documentos_saldo', 'documentos_saldo_saldo_valido', '(total_centavos >= 0 AND saldo_centavos BETWEEN 0 AND total_centavos) OR (total_centavos < 0 AND saldo_centavos BETWEEN total_centavos AND 0)', ['total_centavos', 'saldo_centavos']);
        EsquemaFinanciero::check('documentos_saldo', 'documentos_saldo_total', 'subtotal_centavos + impuesto_centavos = total_centavos', ['subtotal_centavos', 'impuesto_centavos', 'total_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documentos_saldo');
    }
};
