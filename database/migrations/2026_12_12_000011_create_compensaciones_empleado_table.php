<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial de sueldo base (centavos) y periodicidad con vigencia. No es nómina: sin cálculos fiscales ni timbrado.
     * Los registros no se editan: un cambio crea un registro nuevo y cierra la vigencia del anterior.
     */
    public function up(): void
    {
        Schema::create('compensaciones_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->unsignedBigInteger('sueldo_base_centavos');
            $table->string('periodicidad', 20);
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empleado_id', 'vigente_desde']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('compensaciones_empleado');
    }
};
