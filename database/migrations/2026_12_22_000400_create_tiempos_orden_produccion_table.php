<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tiempos reales de una OP: de máquina (genera un `registros_uso_maquina` con fuente `orden_produccion`) o de
     * mano de obra de un empleado (ligado a su `actividades_empleado` con `asignable` = la OP).
     * No se editan ni se borran: se anulan con motivo (y se anula el uso de máquina correspondiente).
     */
    public function up(): void
    {
        Schema::create('tiempos_orden_produccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_produccion_id')->constrained('ordenes_produccion')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->foreignId('operacion_receta_id')->nullable()->constrained('operaciones_receta')->restrictOnDelete();
            $table->foreignId('maquina_id')->nullable()->constrained('maquinas')->restrictOnDelete();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->foreignId('registro_uso_maquina_id')->nullable()->constrained('registros_uso_maquina')->restrictOnDelete();
            $table->foreignId('actividad_empleado_id')->nullable()->constrained('actividades_empleado')->restrictOnDelete();
            $table->dateTime('inicio');
            $table->dateTime('fin');
            $table->decimal('minutos', 14, 4);
            $table->string('notas', 500)->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('anulado_en')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->timestamps();

            $table->index(['orden_produccion_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiempos_orden_produccion');
    }
};
