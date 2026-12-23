<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Órdenes de producción (PRODUCTION.md §1). Nunca se eliminan: se cancelan por estado.
     *
     * - Idempotencia por línea de pedido: único (`linea_pedido_id`, `numero_division`); las OP de stock y
     *   retrabajo tienen `linea_pedido_id` NULL y el índice no las limita.
     * - Al planificar se congelan `version_receta_id` y la instantánea del costo estándar
     *   (`instantanea_costo_estandar` y `costo_estimado_*_centavos`); nunca se recalculan.
     * - `costo_real_*_centavos` se guardan al terminar o rechazar. Solo material, insumos y empaque son
     *   capitalizables (§5.3); máquina, mano de obra, indirectos y otros son datos gerenciales.
     * - `finalizada_en` marca la entrada a un estado final (terminada, rechazada, cancelada): la producción en
     *   proceso al corte se calcula con las OP no finalizadas a esa fecha.
     */
    public function up(): void
    {
        Schema::create('ordenes_produccion', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->string('origen', 20)->index();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('linea_pedido_id')->nullable()->constrained('lineas_pedido')->restrictOnDelete();
            $table->unsignedSmallInteger('numero_division')->default(1);
            $table->foreignId('orden_origen_id')->nullable()->constrained('ordenes_produccion')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('variante_producto_id')->constrained('variantes_producto')->restrictOnDelete();
            $table->foreignId('receta_id')->constrained('recetas')->restrictOnDelete();
            $table->foreignId('version_receta_id')->nullable()->constrained('versiones_receta')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('maquina_id')->nullable()->constrained('maquinas')->restrictOnDelete();
            $table->string('estado', 20)->default('borrador')->index();
            $table->unsignedTinyInteger('prioridad')->default(2);
            $table->date('fecha_compromiso')->nullable();
            $table->decimal('cantidad_planeada', 14, 4);
            $table->decimal('cantidad_producida', 14, 4)->default(0);
            $table->decimal('cantidad_aprobada', 14, 4)->default(0);
            $table->decimal('cantidad_rechazada', 14, 4)->default(0);
            $table->string('motivo_rechazo', 500)->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->string('motivo_pausa', 500)->nullable();
            $table->json('instantanea_costo_estandar')->nullable();
            $table->bigInteger('costo_estimado_materiales_centavos')->nullable();
            $table->bigInteger('costo_estimado_insumos_centavos')->nullable();
            $table->bigInteger('costo_estimado_empaque_centavos')->nullable();
            $table->bigInteger('costo_estimado_maquina_centavos')->nullable();
            $table->bigInteger('costo_estimado_mano_obra_centavos')->nullable();
            $table->bigInteger('costo_estimado_indirectos_centavos')->nullable();
            $table->bigInteger('costo_estimado_otros_centavos')->nullable();
            $table->bigInteger('costo_estimado_total_centavos')->nullable();
            $table->bigInteger('costo_real_materiales_centavos')->nullable();
            $table->bigInteger('costo_real_insumos_centavos')->nullable();
            $table->bigInteger('costo_real_empaque_centavos')->nullable();
            $table->bigInteger('costo_real_maquina_centavos')->nullable();
            $table->bigInteger('costo_real_mano_obra_centavos')->nullable();
            $table->bigInteger('costo_real_indirectos_centavos')->nullable();
            $table->bigInteger('costo_real_otros_centavos')->nullable();
            $table->bigInteger('costo_real_total_centavos')->nullable();
            $table->bigInteger('costo_merma_centavos')->nullable();
            $table->timestamp('planificada_en')->nullable();
            $table->timestamp('liberada_en')->nullable();
            $table->timestamp('iniciada_en')->nullable();
            $table->timestamp('terminada_en')->nullable();
            $table->timestamp('finalizada_en')->nullable()->index();
            $table->text('notas')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['linea_pedido_id', 'numero_division']);
            $table->index(['estado', 'prioridad', 'fecha_compromiso']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes_produccion');
    }
};
