<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alertas preventivas. `plan_abierto_id` = plan mientras la alerta está abierta y NULL después:
     * el índice único garantiza una sola alerta abierta por plan aunque el comando y el registro de uso corran a la vez.
     */
    public function up(): void
    {
        Schema::create('alertas_mantenimiento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maquina_id')->constrained('maquinas')->restrictOnDelete();
            $table->foreignId('plan_mantenimiento_id')->constrained('planes_mantenimiento')->restrictOnDelete();
            $table->unsignedBigInteger('plan_abierto_id')->nullable()->unique();
            $table->string('motivo', 20);
            $table->string('mensaje', 255);
            $table->string('estado', 20)->default('abierta')->index();
            $table->dateTime('generada_en');
            $table->dateTime('atendida_en')->nullable();
            $table->foreignId('atendida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('mantenimiento_maquina_id')->nullable()->constrained('mantenimientos_maquina')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alertas_mantenimiento');
    }
};
