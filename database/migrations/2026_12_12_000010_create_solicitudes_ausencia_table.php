<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vacaciones, permisos y ausencias: solicitada → aprobada | rechazada | cancelada.
     * `dias` = días naturales del periodo (inclusive).
     */
    public function up(): void
    {
        Schema::create('solicitudes_ausencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->unsignedSmallInteger('dias');
            $table->string('motivo', 1000)->nullable();
            $table->string('estado', 20)->default('solicitada')->index();
            $table->foreignId('solicitada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelta_en')->nullable();
            $table->string('comentario_resolucion', 500)->nullable();
            $table->timestamps();

            $table->index(['empleado_id', 'estado']);
            $table->index(['fecha_inicio', 'fecha_fin']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes_ausencia');
    }
};
