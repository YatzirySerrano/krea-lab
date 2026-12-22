<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hoja de conteo: existencia teórica congelada al iniciar, cantidad contada y diferencia (contada − teórica).
     * `movimiento_inventario_id` enlaza el ajuste generado al cerrar (clave de idempotencia por línea).
     * Misma técnica de unicidad con NULL que `existencias` (columnas generadas COALESCE(id, 0)).
     */
    public function up(): void
    {
        Schema::create('lineas_conteo_fisico', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conteo_fisico_id')->constrained('conteos_fisicos')->cascadeOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->foreignId('ubicacion_almacen_id')->nullable()->constrained('ubicaciones_almacen')->restrictOnDelete();
            $table->foreignId('lote_inventario_id')->nullable()->constrained('lotes_inventario')->restrictOnDelete();
            $table->unsignedBigInteger('clave_ubicacion')->storedAs('coalesce(ubicacion_almacen_id, 0)');
            $table->unsignedBigInteger('clave_lote')->storedAs('coalesce(lote_inventario_id, 0)');
            $table->decimal('cantidad_teorica', 14, 4);
            $table->decimal('cantidad_contada', 14, 4)->nullable();
            $table->decimal('diferencia', 14, 4)->nullable();
            $table->foreignId('movimiento_inventario_id')->nullable()->constrained('movimientos_inventario')->restrictOnDelete();
            $table->string('notas', 255)->nullable();
            $table->foreignId('contada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['conteo_fisico_id', 'articulo_inventario_id', 'clave_ubicacion', 'clave_lote'], 'lineas_conteo_fisico_articulo_ubicacion_lote_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_conteo_fisico');
    }
};
