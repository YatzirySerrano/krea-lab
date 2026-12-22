<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipos de máquina administrables (impresora FDM, resina, láser, auxiliares, herramientas…).
     * Catálogo: se desactiva, no se elimina.
     */
    public function up(): void
    {
        Schema::create('tipos_maquina', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 120);
            $table->string('descripcion', 500)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_maquina');
    }
};
