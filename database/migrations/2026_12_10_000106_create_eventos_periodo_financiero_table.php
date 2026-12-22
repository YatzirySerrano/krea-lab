<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial inmutable de cierres y reaperturas; conserva cada instantánea.
     */
    public function up(): void
    {
        Schema::create('eventos_periodo_financiero', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->string('accion', 20);
            $table->string('motivo', 500)->nullable();
            $table->json('resumen')->nullable();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('ocurrio_en')->useCurrent();
        });

        EsquemaFinanciero::soloInsercion('eventos_periodo_financiero');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eventos_periodo_financiero');
    }
};
