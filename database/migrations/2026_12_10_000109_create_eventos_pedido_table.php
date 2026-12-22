<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Línea temporal inmutable del pedido (cambios de estado, pagos, entregas, cancelación).
     */
    public function up(): void
    {
        Schema::create('eventos_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->string('tipo', 40);
            $table->string('dimension', 20)->nullable();
            $table->string('estado_anterior', 30)->nullable();
            $table->string('estado_nuevo', 30)->nullable();
            $table->string('descripcion', 500);
            $table->json('datos')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('ocurrio_en')->useCurrent();

            $table->index(['pedido_id', 'id']);
        });

        EsquemaFinanciero::soloInsercion('eventos_pedido');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eventos_pedido');
    }
};
