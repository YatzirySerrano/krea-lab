<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mantenimientos preventivos y correctivos. Las incidencias (fallas) son correctivos con
     * `es_incidencia = true`. Se cancelan por estado, nunca se eliminan.
     * Los costos son informativos; el gasto real del servicio es el documento por pagar `documento_saldo_id`
     * (FINANCIAL_RULES §2.2), creado con `RegistrarGasto` una sola vez por mantenimiento.
     */
    public function up(): void
    {
        Schema::create('mantenimientos_maquina', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maquina_id')->constrained('maquinas')->restrictOnDelete();
            $table->foreignId('plan_mantenimiento_id')->nullable()->constrained('planes_mantenimiento')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->string('estado', 20)->default('programado')->index();
            $table->boolean('es_incidencia')->default(false);
            $table->string('titulo', 160);
            $table->text('descripcion')->nullable();
            $table->date('programado_para')->nullable()->index();
            $table->dateTime('inicio')->nullable();
            $table->dateTime('fin')->nullable();
            $table->decimal('horometro_horas', 14, 4)->nullable();
            $table->unsignedBigInteger('costo_refacciones_centavos')->default(0);
            $table->unsignedBigInteger('costo_servicio_centavos')->default(0);
            $table->string('proveedor_servicio', 160)->nullable();
            $table->text('refacciones_usadas')->nullable();
            $table->text('notas')->nullable();
            $table->string('estado_maquina_anterior', 30)->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('documento_saldo_id')->nullable()->constrained('documentos_saldo')->restrictOnDelete();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('completado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['maquina_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mantenimientos_maquina');
    }
};
