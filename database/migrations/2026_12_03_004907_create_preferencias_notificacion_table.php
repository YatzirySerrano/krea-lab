<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferencias de notificación por usuario, tipo y canal. La ausencia de fila significa «valor por omisión del tipo»
 * (ver App\Support\Notificaciones\TiposNotificacion).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preferencias_notificacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->string('tipo', 60);
            $table->string('canal', 20);
            $table->boolean('activo');
            $table->timestamps();

            $table->unique(['usuario_id', 'tipo', 'canal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preferencias_notificacion');
    }
};
