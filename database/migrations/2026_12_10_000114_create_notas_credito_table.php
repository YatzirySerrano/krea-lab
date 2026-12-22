<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notas de crédito internas (no fiscales) ligadas a una venta. Reducen ventas netas en su fecha (FINANCIAL_RULES §5.2).
     */
    public function up(): void
    {
        Schema::create('notas_credito', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->string('motivo', 20);
            $table->string('descripcion', 500)->nullable();
            $table->timestamp('fecha')->index();
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuesto_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('clave_idempotencia', 150)->unique();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::soloInsercion('notas_credito');
        EsquemaFinanciero::check('notas_credito', 'notas_credito_importes', 'total_centavos > 0 AND subtotal_centavos + impuesto_centavos = total_centavos', ['total_centavos', 'subtotal_centavos', 'impuesto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notas_credito');
    }
};
