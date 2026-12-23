<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liga cada venta de mostrador con la sesión de caja que la cobró (la venta vive en `ventas`). La cancelación
     * se hace por reversa (nota de crédito + reembolsos); aquí solo cambia el estado y se guarda la referencia.
     */
    public function up(): void
    {
        Schema::create('ventas_sesion_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja')->restrictOnDelete();
            $table->foreignId('venta_id')->unique()->constrained('ventas')->restrictOnDelete();
            $table->string('estado', 20)->default('registrada');
            $table->unsignedBigInteger('descuento_promociones_centavos')->default(0);
            $table->unsignedBigInteger('descuento_manual_centavos')->default(0);
            $table->string('clave_idempotencia', 150)->unique();
            $table->foreignId('nota_credito_id')->nullable()->unique()->constrained('notas_credito')->restrictOnDelete();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelada_en')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['sesion_caja_id', 'estado']);
        });

        EsquemaFinanciero::bloquearEliminacion('ventas_sesion_caja');
        EsquemaFinanciero::protegerColumnas('ventas_sesion_caja', ['sesion_caja_id', 'venta_id', 'descuento_promociones_centavos', 'descuento_manual_centavos']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ventas_sesion_caja');
    }
};
