<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora inmutable de auditoría. No se actualiza ni se elimina desde la aplicación.
     */
    public function up(): void
    {
        Schema::create('registros_auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('usuario_nombre')->nullable();
            $table->string('accion', 60);
            $table->string('modulo', 60);
            $table->string('entidad_tipo', 120)->nullable();
            $table->string('entidad_id', 64)->nullable();
            $table->string('descripcion')->nullable();
            $table->json('valores_anteriores')->nullable();
            $table->json('valores_nuevos')->nullable();
            $table->json('contexto')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->string('direccion_ip', 45)->nullable();
            $table->string('agente_usuario', 500)->nullable();
            $table->uuid('id_correlacion')->nullable();
            $table->string('origen', 20)->default('web');
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['modulo', 'accion']);
            $table->index(['entidad_tipo', 'entidad_id']);
            $table->index('id_correlacion');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('registros_auditoria');
    }
};
