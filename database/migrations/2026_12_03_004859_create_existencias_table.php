<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Saldo por almacén, artículo, ubicación interna (opcional) y lote (opcional). Solo lo modifica el servicio de
     * inventario, siempre junto con un movimiento.
     *
     * Unicidad con NULL: en MySQL dos NULL no colisionan en un índice único, así que la llave única usa columnas
     * generadas almacenadas `clave_ubicacion` y `clave_lote` = COALESCE(id, 0). Sin ubicación o sin lote la clave
     * vale 0 (los ids reales empiezan en 1), y el par almacén + artículo sin ubicación ni lote sigue siendo único.
     */
    public function up(): void
    {
        Schema::create('existencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->foreignId('ubicacion_almacen_id')->nullable()->constrained('ubicaciones_almacen')->restrictOnDelete();
            $table->foreignId('lote_inventario_id')->nullable()->constrained('lotes_inventario')->restrictOnDelete();
            $table->unsignedBigInteger('clave_ubicacion')->storedAs('coalesce(ubicacion_almacen_id, 0)');
            $table->unsignedBigInteger('clave_lote')->storedAs('coalesce(lote_inventario_id, 0)');
            $table->decimal('cantidad', 14, 4)->default(0);
            $table->decimal('cantidad_reservada', 14, 4)->default(0);
            $table->timestamps();

            $table->unique(['almacen_id', 'articulo_inventario_id', 'clave_ubicacion', 'clave_lote'], 'existencias_almacen_articulo_ubicacion_lote_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('existencias');
    }
};
