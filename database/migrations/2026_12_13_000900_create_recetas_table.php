<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Receta (lista de materiales y proceso) de un producto o de una variante concreta.
     * `variante_producto_id` NULL = aplica a las variantes sin receta propia. Se desactiva, no se elimina.
     */
    public function up(): void
    {
        Schema::create('recetas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('variante_producto_id')->nullable()->constrained('variantes_producto')->restrictOnDelete();
            $table->string('nombre', 160);
            $table->boolean('activo')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['producto_id', 'variante_producto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recetas');
    }
};
