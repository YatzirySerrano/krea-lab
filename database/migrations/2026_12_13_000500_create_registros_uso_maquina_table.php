<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Uso de máquina (base del horómetro y de la depreciación gerencial por horas).
     * Inmutable: un registro erróneo se anula (`anulado_en` + motivo), nunca se edita ni elimina.
     * `origen_type/origen_id` (polimórfico, nullable) sustituye a `orden_produccion_id`: el bloque de
     * producción registrará el uso con la OP como origen y `fuente = orden_produccion`.
     */
    public function up(): void
    {
        Schema::create('registros_uso_maquina', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maquina_id')->constrained('maquinas')->restrictOnDelete();
            $table->dateTime('inicio');
            $table->dateTime('fin');
            $table->decimal('minutos', 14, 4);
            $table->string('fuente', 20)->default('manual');
            $table->nullableMorphs('origen');
            $table->string('notas', 500)->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('anulado_en')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->timestamps();

            $table->index(['maquina_id', 'inicio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_uso_maquina');
    }
};
