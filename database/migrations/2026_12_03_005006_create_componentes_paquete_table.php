<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Componentes de un producto tipo paquete: variantes de otros productos con su cantidad por paquete.
     * El paquete no tiene existencias propias: su disponibilidad es el mínimo que permiten sus componentes.
     */
    public function up(): void
    {
        Schema::create('componentes_paquete', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('variante_producto_id')->constrained('variantes_producto')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->unique(['producto_id', 'variante_producto_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('componentes_paquete');
    }
};
