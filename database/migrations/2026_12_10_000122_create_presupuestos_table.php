<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Presupuesto financiero por periodo y categoría (no es una cotización a clientes).
     */
    public function up(): void
    {
        Schema::create('presupuestos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_financiero_id')->constrained('periodos_financieros')->restrictOnDelete();
            $table->foreignId('categoria_financiera_id')->constrained('categorias_financieras')->restrictOnDelete();
            $table->unsignedBigInteger('monto_centavos');
            $table->string('notas', 500)->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['periodo_financiero_id', 'categoria_financiera_id'], 'presupuestos_periodo_categoria_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('presupuestos');
    }
};
