<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas de negocio de la tienda. Solo se muestran al público si están publicadas, visibles y disponibles.
     * Una línea «próximamente» (p. ej. sublimación) existe con `disponible = false`.
     */
    public function up(): void
    {
        Schema::create('lineas_negocio', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 120);
            $table->string('slug', 140)->unique();
            $table->string('resumen', 300);
            $table->text('descripcion')->nullable();
            $table->foreignId('archivo_medio_id')->nullable()->constrained('archivos_medios')->restrictOnDelete();
            $table->foreignId('pagina_contenido_id')->nullable()->constrained('paginas_contenido')->nullOnDelete();
            $table->foreignId('categoria_producto_id')->nullable()->constrained('categorias_productos')->nullOnDelete();
            $table->foreignId('coleccion_id')->nullable()->constrained('colecciones')->nullOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('visible')->default(true);
            $table->boolean('disponible')->default(false);
            $table->boolean('publicada')->default(false);
            $table->timestamps();

            $table->index(['publicada', 'visible', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lineas_negocio');
    }
};
