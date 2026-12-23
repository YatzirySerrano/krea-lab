<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consumo por componente de la versión congelada (PRODUCTION.md §3.2). Una fila por componente.
     *
     * - `cantidad_estimada` = cantidad por unidad × unidades planeadas × (1 + merma %), en la unidad del artículo.
     * - `costo_estimado_unitario_centavos`: CPP de la instantánea al planificar (DECIMAL 18,6).
     * - `costo_unitario_centavos`: CPP con el que salió el consumo al iniciar.
     * - `costo_total_centavos` = − Σ costo de los movimientos de inventario del componente (consumo, ajustes y
     *   reintegros): exactamente lo que salió del almacén hacia la producción en proceso.
     */
    public function up(): void
    {
        Schema::create('consumos_orden_produccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_produccion_id')->constrained('ordenes_produccion')->restrictOnDelete();
            $table->foreignId('componente_receta_id')->constrained('componentes_receta')->restrictOnDelete();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->decimal('cantidad_estimada', 14, 4);
            $table->decimal('cantidad_real', 14, 4)->nullable();
            $table->decimal('cantidad_recuperada', 14, 4)->default(0);
            $table->decimal('costo_estimado_unitario_centavos', 18, 6)->nullable();
            $table->decimal('costo_unitario_centavos', 18, 6)->nullable();
            $table->bigInteger('costo_total_centavos')->default(0);
            $table->timestamps();

            $table->unique(['orden_produccion_id', 'componente_receta_id'], 'consumos_op_componente_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumos_orden_produccion');
    }
};
