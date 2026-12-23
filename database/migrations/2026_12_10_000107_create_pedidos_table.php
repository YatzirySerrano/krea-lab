<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Compromiso comercial con el cliente. Estados por dimensión (general, pago, fabricación, entrega). Importes calculados en el servidor.
     */
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('canal', 30)->index();
            $table->string('estado', 20)->default('borrador');
            $table->string('estado_pago', 20)->default('pendiente')->index();
            $table->string('estado_fabricacion', 20)->default('no_requiere');
            $table->string('estado_entrega', 20)->default('pendiente')->index();
            $table->unsignedBigInteger('importe_bruto_centavos')->default(0);
            $table->unsignedBigInteger('descuento_global_centavos')->default(0);
            $table->unsignedBigInteger('descuento_centavos')->default(0);
            $table->unsignedBigInteger('subtotal_centavos')->default(0);
            $table->unsignedBigInteger('impuesto_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos')->default(0);
            $table->json('direccion_entrega')->nullable();
            $table->json('contacto')->nullable();
            $table->timestamp('terminos_aceptados_en')->nullable();
            $table->string('huella_terminos', 64)->nullable();
            $table->text('notas')->nullable();
            $table->text('notas_internas')->nullable();
            $table->timestamp('confirmado_en')->nullable();
            $table->timestamp('entregado_en')->nullable();
            $table->timestamp('cancelado_en')->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });

        EsquemaFinanciero::bloquearEliminacion('pedidos');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
