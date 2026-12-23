<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cotizaciones a clientes por versión: (`folio`, `version`) único. Una versión enviada no se edita; la respuesta
     * del cliente guarda fecha, IP y agente. `pedido_id` único garantiza una sola conversión a pedido.
     */
    public function up(): void
    {
        Schema::create('cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('folio', 30);
            $table->unsignedSmallInteger('version');
            $table->foreignId('cotizacion_anterior_id')->nullable()->constrained('cotizaciones')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('estado', 20)->index();
            $table->string('titulo', 160);
            $table->text('descripcion')->nullable();
            $table->text('condiciones')->nullable();
            $table->text('notas_internas')->nullable();
            $table->date('vigente_hasta');
            $table->unsignedBigInteger('importe_bruto_centavos')->default(0);
            $table->unsignedBigInteger('descuento_global_centavos')->default(0);
            $table->unsignedBigInteger('descuento_centavos')->default(0);
            $table->unsignedBigInteger('subtotal_centavos')->default(0);
            $table->unsignedBigInteger('impuesto_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos')->default(0);
            $table->unsignedBigInteger('costo_estandar_centavos')->nullable();
            $table->foreignId('descuento_autorizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('enviada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('enviada_en')->nullable();
            $table->string('correo_envio', 255)->nullable();
            $table->timestamp('respondida_en')->nullable();
            $table->string('respuesta_ip', 45)->nullable();
            $table->string('respuesta_agente', 255)->nullable();
            $table->foreignId('respondida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_rechazo', 500)->nullable();
            $table->foreignId('pedido_id')->nullable()->unique()->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('convertida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('convertida_en')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelada_en')->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['folio', 'version']);
            $table->index(['cliente_id', 'estado']);
        });

        EsquemaFinanciero::bloquearEliminacion('cotizaciones');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cotizaciones');
    }
};
