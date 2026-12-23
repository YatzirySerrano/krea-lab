<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora inmutable de transiciones de estado de cada OP (PRODUCTION.md §1.2). Solo se insertan filas.
     */
    public function up(): void
    {
        Schema::create('eventos_orden_produccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_produccion_id')->constrained('ordenes_produccion')->restrictOnDelete();
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20);
            $table->string('motivo', 500)->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('ocurrio_en');

            $table->index(['orden_produccion_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_orden_produccion');
    }
};
