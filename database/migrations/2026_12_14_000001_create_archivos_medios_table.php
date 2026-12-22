<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Biblioteca de medios del CMS. Las imágenes se publican como variantes WebP en el disco `public`
     * (`variantes` JSON con ancho y ruta); el original de una imagen se conserva en el disco privado `local`.
     */
    public function up(): void
    {
        Schema::create('archivos_medios', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 10);
            $table->string('nombre_original', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->string('ruta', 255);
            $table->string('ruta_original', 255)->nullable();
            $table->json('variantes')->nullable();
            $table->string('ruta_poster', 255)->nullable();
            $table->unsignedInteger('ancho')->nullable();
            $table->unsignedInteger('alto')->nullable();
            $table->string('texto_alternativo', 300)->nullable();
            $table->boolean('es_decorativa')->default(false);
            $table->unsignedTinyInteger('foco_x')->default(50);
            $table->unsignedTinyInteger('foco_y')->default(50);
            $table->string('credito', 200)->nullable();
            $table->string('licencia', 200)->nullable();
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tipo', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archivos_medios');
    }
};
