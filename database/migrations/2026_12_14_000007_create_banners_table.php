<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anuncios breves de la tienda con vigencia opcional (UTC). Texto plano; el enlace es interno o https.
     */
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('texto', 200);
            $table->string('enlace_texto', 60)->nullable();
            $table->string('enlace_url', 255)->nullable();
            $table->timestamp('inicia_en')->nullable();
            $table->timestamp('termina_en')->nullable();
            $table->boolean('visible')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();

            $table->index(['visible', 'inicia_en', 'termina_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
