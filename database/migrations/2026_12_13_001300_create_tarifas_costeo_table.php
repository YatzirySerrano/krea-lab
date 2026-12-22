<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tarifas de costeo con vigencia. Nunca se edita el valor: una tarifa nueva cierra la vigencia de la
     * anterior (`vigente_hasta`). Vacía hasta que el propietario la configure; no hay valores precargados.
     */
    public function up(): void
    {
        Schema::create('tarifas_costeo', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 60);
            $table->decimal('valor', 18, 6);
            $table->dateTime('vigente_desde');
            $table->dateTime('vigente_hasta')->nullable();
            $table->string('notas', 500)->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['clave', 'vigente_desde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarifas_costeo');
    }
};
