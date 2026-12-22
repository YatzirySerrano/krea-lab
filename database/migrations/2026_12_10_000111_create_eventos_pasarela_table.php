<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Eventos recibidos de la pasarela. `clave_idempotencia` única descarta webhooks duplicados (docs/OPENPAY.md §9.2).
     */
    public function up(): void
    {
        Schema::create('eventos_pasarela', function (Blueprint $table) {
            $table->id();
            $table->string('pasarela', 20);
            $table->string('clave_idempotencia', 64)->unique();
            $table->string('tipo', 60);
            $table->string('id_cargo_pasarela', 64)->nullable()->index();
            $table->timestamp('fecha_evento')->nullable();
            $table->text('carga_util')->nullable();
            $table->string('estado_procesamiento', 20)->default('pendiente')->index();
            $table->timestamp('procesado_en')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('eventos_pasarela');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eventos_pasarela');
    }
};
