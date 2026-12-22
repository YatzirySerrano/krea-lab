<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Refacciones y accesorios de una máquina, opcionalmente ligados a un artículo de inventario.
     * Catálogo: se desactivan (`activo`), no se eliminan.
     */
    public function up(): void
    {
        Schema::create('refacciones_maquina', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maquina_id')->constrained('maquinas')->restrictOnDelete();
            $table->string('tipo', 20)->default('refaccion');
            $table->string('nombre', 160);
            $table->string('numero_parte', 120)->nullable();
            $table->foreignId('articulo_inventario_id')->nullable()->constrained('articulos_inventario')->restrictOnDelete();
            $table->string('notas', 500)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refacciones_maquina');
    }
};
