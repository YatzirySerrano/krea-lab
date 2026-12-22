<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expediente del empleado. Archivos solo en el disco privado `local`; se descargan por una ruta autorizada y auditada.
     * Retirar un documento es un borrado lógico: el archivo se conserva para la trazabilidad.
     */
    public function up(): void
    {
        Schema::create('documentos_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('tipo', 40);
            $table->string('titulo', 160);
            $table->string('ruta');
            $table->string('nombre_original');
            $table->string('tipo_mime', 100);
            $table->unsignedInteger('tamano_bytes');
            $table->string('notas', 500)->nullable();
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['empleado_id', 'tipo']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documentos_empleado');
    }
};
