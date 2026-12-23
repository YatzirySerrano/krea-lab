<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas devueltas (cantidad sobre una línea de venta) con el resultado de la inspección de lo recibido.
     */
    public function up(): void
    {
        Schema::create('lineas_devolucion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devolucion_id')->constrained('devoluciones')->restrictOnDelete();
            $table->foreignId('linea_venta_id')->constrained('lineas_venta')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4);
            $table->boolean('es_personalizado')->default(false);
            $table->decimal('cantidad_recibida', 14, 4)->nullable();
            $table->string('condicion', 20)->nullable();
            $table->string('notas_inspeccion', 500)->nullable();
            $table->foreignId('movimiento_reposicion_id')->nullable()->constrained('movimientos_inventario')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['devolucion_id', 'linea_venta_id']);
        });

        EsquemaFinanciero::bloquearEliminacion('lineas_devolucion');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_devolucion');
    }
};
