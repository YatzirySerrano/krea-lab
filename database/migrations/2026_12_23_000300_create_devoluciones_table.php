<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Devoluciones de clientes sobre ventas reconocidas. Nunca se borran: se rechazan o cancelan. La resolución liga
     * la nota de crédito y el reembolso que la ejecutaron (FINANCIAL_RULES §5.2–§5.3).
     */
    public function up(): void
    {
        Schema::create('devoluciones', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('origen', 10);
            $table->string('estado', 20)->index();
            $table->string('motivo', 30);
            $table->string('descripcion', 1000);
            $table->string('resolucion_solicitada', 20)->nullable();
            $table->string('resolucion', 20)->nullable();
            $table->foreignId('nota_credito_id')->nullable()->constrained('notas_credito')->restrictOnDelete();
            $table->foreignId('reembolso_id')->nullable()->constrained('reembolsos')->restrictOnDelete();
            $table->string('notas_internas', 1000)->nullable();
            $table->string('motivo_rechazo', 500)->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('solicitada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('aprobada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('aprobada_en')->nullable();
            $table->foreignId('rechazada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rechazada_en')->nullable();
            $table->foreignId('recibida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('recibida_en')->nullable();
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resuelta_en')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelada_en')->nullable();
            $table->string('clave_idempotencia', 150)->unique();
            $table->timestamps();

            $table->index(['cliente_id', 'estado']);
        });

        EsquemaFinanciero::bloquearEliminacion('devoluciones');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devoluciones');
    }
};
