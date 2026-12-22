<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Venta reconocida (ingreso). Se crea solo al entregar (FINANCIAL_RULES §3); inmutable: se corrige con notas de crédito.
     */
    public function up(): void
    {
        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->string('canal', 30);
            $table->unsignedBigInteger('importe_bruto_centavos');
            $table->unsignedBigInteger('descuento_centavos');
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuesto_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->timestamp('reconocida_en')->index();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('clave_idempotencia', 150)->unique();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        EsquemaFinanciero::soloInsercion('ventas');
        EsquemaFinanciero::check('ventas', 'ventas_importes', 'subtotal_centavos + impuesto_centavos = total_centavos AND subtotal_centavos + descuento_centavos = importe_bruto_centavos', ['subtotal_centavos', 'impuesto_centavos', 'total_centavos', 'descuento_centavos', 'importe_bruto_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ventas');
    }
};
