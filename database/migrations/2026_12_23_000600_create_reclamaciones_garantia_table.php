<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reclamaciones sobre una garantía vigente. `costo_centavos` (reparación o costo de la pieza repuesta) solo se
     * muestra con `comercial.costos.consultar`.
     */
    public function up(): void
    {
        Schema::create('reclamaciones_garantia', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('garantia_id')->constrained('garantias')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->string('origen', 10);
            $table->string('estado', 20)->index();
            $table->decimal('cantidad', 14, 4);
            $table->string('descripcion_falla', 1000);
            $table->string('diagnostico', 1000)->nullable();
            $table->foreignId('diagnosticada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('diagnosticada_en')->nullable();
            $table->string('resolucion', 20)->nullable();
            $table->string('detalle_resolucion', 1000)->nullable();
            $table->foreignId('nota_credito_id')->nullable()->constrained('notas_credito')->restrictOnDelete();
            $table->foreignId('movimiento_inventario_id')->nullable()->constrained('movimientos_inventario')->restrictOnDelete();
            $table->unsignedBigInteger('costo_centavos')->nullable();
            $table->string('motivo_rechazo', 500)->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('solicitada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resuelta_en')->nullable();
            $table->foreignId('rechazada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rechazada_en')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelada_en')->nullable();
            $table->string('clave_idempotencia', 150)->unique();
            $table->timestamps();

            $table->index(['cliente_id', 'estado']);
        });

        EsquemaFinanciero::bloquearEliminacion('reclamaciones_garantia');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reclamaciones_garantia');
    }
};
