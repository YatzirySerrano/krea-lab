<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Planes de mantenimiento preventivo: cada N horas de uso y/o cada N días, con aviso anticipado (%).
     * `horometro_base_horas` y `fecha_base` se reinician al completar un mantenimiento del plan.
     */
    public function up(): void
    {
        Schema::create('planes_mantenimiento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maquina_id')->constrained('maquinas')->restrictOnDelete();
            $table->string('descripcion', 255);
            $table->decimal('cada_horas', 14, 4)->nullable();
            $table->unsignedInteger('cada_dias')->nullable();
            $table->decimal('aviso_anticipado_porcentaje', 9, 6)->default(0);
            $table->decimal('horometro_base_horas', 14, 4)->default(0);
            $table->date('fecha_base');
            $table->boolean('activo')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planes_mantenimiento');
    }
};
