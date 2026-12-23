<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Garantía de una línea de venta. La vigencia se fija al registrarla (producto o política general) y no cambia
     * aunque la política se modifique después.
     */
    public function up(): void
    {
        Schema::create('garantias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('linea_venta_id')->unique()->constrained('lineas_venta')->restrictOnDelete();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('variante_producto_id')->nullable()->constrained('variantes_producto')->restrictOnDelete();
            $table->string('descripcion', 250);
            $table->decimal('cantidad', 14, 4);
            $table->string('fuente', 20);
            $table->unsignedSmallInteger('dias_vigencia');
            $table->string('cobertura', 500)->nullable();
            $table->timestamp('inicia_en');
            $table->timestamp('vence_en')->index();
            $table->timestamps();

            $table->index(['cliente_id', 'vence_en']);
        });

        EsquemaFinanciero::soloInsercion('garantias');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('garantias');
    }
};
