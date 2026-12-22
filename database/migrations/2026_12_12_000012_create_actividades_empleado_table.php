<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Actividades asignadas a un empleado. `asignable_type`/`asignable_id` (nullable, polimórfica) quedan reservadas para
     * vincular en el futuro una orden de producción u otra entidad; hoy no se asignan desde la interfaz.
     */
    public function up(): void
    {
        Schema::create('actividades_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('titulo', 160);
            $table->text('descripcion')->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->date('fecha');
            $table->date('fecha_limite')->nullable();
            $table->timestamp('completada_en')->nullable();
            $table->nullableMorphs('asignable');
            $table->foreignId('asignada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empleado_id', 'estado']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('actividades_empleado');
    }
};
