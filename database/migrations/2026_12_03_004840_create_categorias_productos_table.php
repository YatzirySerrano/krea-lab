<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Categorías y subcategorías (autorreferencia). No se elimina una categoría con hijas o productos.
     */
    public function up(): void
    {
        Schema::create('categorias_productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_padre_id')->nullable()->constrained('categorias_productos')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->string('slug', 140)->unique();
            $table->text('descripcion')->nullable();
            $table->string('imagen_ruta')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('visible')->default(true);
            $table->string('seo_titulo', 70)->nullable();
            $table->string('seo_descripcion', 170)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categorias_productos');
    }
};
