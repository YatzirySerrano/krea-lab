<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Páginas administrables. Las secciones de `secciones_contenido` son el borrador editable;
     * al publicar se guarda una instantánea en `contenido_publicado` (lo único que ve el público) y su huella.
     * Las páginas legales requieren aprobación de la versión publicada (`huella_aprobada`).
     */
    public function up(): void
    {
        Schema::create('paginas_contenido', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140)->unique();
            $table->string('titulo', 160);
            $table->string('tipo', 20);
            $table->string('estado', 20)->default('borrador');
            $table->json('contenido_publicado')->nullable();
            $table->char('huella_publicada', 64)->nullable();
            $table->timestamp('publicada_en')->nullable();
            $table->foreignId('publicada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('requiere_aprobacion_legal')->default(false);
            $table->timestamp('aprobada_en')->nullable();
            $table->foreignId('aprobada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->char('huella_aprobada', 64)->nullable();
            $table->string('seo_titulo', 70)->nullable();
            $table->string('seo_descripcion', 170)->nullable();
            $table->foreignId('seo_imagen_id')->nullable()->constrained('archivos_medios')->restrictOnDelete();
            $table->string('seo_canonica', 255)->nullable();
            $table->boolean('indexable')->default(true);
            $table->timestamps();

            $table->index(['tipo', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paginas_contenido');
    }
};
