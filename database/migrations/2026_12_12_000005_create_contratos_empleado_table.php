<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contratos del empleado (historial). El archivo, si existe, vive en el disco privado `local`.
     */
    public function up(): void
    {
        Schema::create('contratos_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->string('notas', 1000)->nullable();
            $table->string('archivo_ruta')->nullable();
            $table->string('archivo_nombre_original')->nullable();
            $table->string('archivo_tipo_mime', 100)->nullable();
            $table->unsignedInteger('archivo_tamano_bytes')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empleado_id', 'fecha_inicio']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contratos_empleado');
    }
};
