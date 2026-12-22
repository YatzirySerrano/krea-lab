<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Secciones (borrador) de una página. `tipo` y `variante` provienen de listas cerradas;
     * `efectos` solo admite booleanos permitidos por tipo y `datos` se valida por tipo (sin HTML).
     */
    public function up(): void
    {
        Schema::create('secciones_contenido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pagina_contenido_id')->constrained('paginas_contenido')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->string('variante', 30);
            $table->string('ancla', 60)->nullable();
            $table->string('superficie', 10);
            $table->json('efectos');
            $table->json('datos');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('visible')->default(true);
            $table->timestamps();

            $table->index(['pagina_contenido_id', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secciones_contenido');
    }
};
