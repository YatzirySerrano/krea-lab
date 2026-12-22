<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Periodos mensuales en zona comercial; límites guardados en UTC. Instantánea de indicadores en `resumen` al cerrar.
     */
    public function up(): void
    {
        Schema::create('periodos_financieros', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->timestamp('inicia_en');
            $table->timestamp('termina_en');
            $table->string('estado', 20)->default('abierto')->index();
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cerrado_en')->nullable();
            $table->json('resumen')->nullable();
            $table->timestamps();

            $table->unique(['anio', 'mes']);
        });

        EsquemaFinanciero::bloquearEliminacion('periodos_financieros');
        EsquemaFinanciero::check('periodos_financieros', 'periodos_financieros_mes_valido', 'mes BETWEEN 1 AND 12', ['mes']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('periodos_financieros');
    }
};
