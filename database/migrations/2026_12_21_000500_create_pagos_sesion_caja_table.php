<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pagos de mostrador de una sesión: cobros (`cobro`) y reembolsos por cancelación (`reembolso`). El dinero vive en
     * `pagos`; aquí se guarda lo propio del mostrador: efectivo recibido, cambio entregado y referencia de la
     * terminal o transferencia (nunca datos de tarjeta). Solo inserción.
     */
    public function up(): void
    {
        Schema::create('pagos_sesion_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja')->restrictOnDelete();
            $table->foreignId('venta_sesion_caja_id')->constrained('ventas_sesion_caja')->restrictOnDelete();
            $table->foreignId('pago_id')->unique()->constrained('pagos')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->string('metodo', 20);
            $table->unsignedBigInteger('monto_centavos');
            $table->unsignedBigInteger('efectivo_recibido_centavos')->nullable();
            $table->unsignedBigInteger('cambio_centavos')->default(0);
            $table->string('referencia', 120)->nullable();
            $table->timestamps();

            $table->index(['sesion_caja_id', 'metodo']);
        });

        EsquemaFinanciero::soloInsercion('pagos_sesion_caja');
        EsquemaFinanciero::check('pagos_sesion_caja', 'pagos_sesion_caja_montos_validos', 'monto_centavos > 0 AND cambio_centavos >= 0', ['monto_centavos', 'cambio_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagos_sesion_caja');
    }
};
