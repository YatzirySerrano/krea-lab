<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Configuraciones globales escalares y tipadas (definidas en App\Support\Configuracion\DefinicionesConfiguracion).
     * Las entidades con estructura propia (métodos de pago, almacenes, etc.) tienen tablas relacionales dedicadas.
     */
    public function up(): void
    {
        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('grupo', 60);
            $table->string('clave', 100);
            $table->text('valor')->nullable();
            $table->boolean('es_cifrado')->default(false);
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['grupo', 'clave']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('configuraciones');
    }
};
