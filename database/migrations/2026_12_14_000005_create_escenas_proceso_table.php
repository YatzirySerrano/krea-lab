<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Escenas de la sección «proceso»: una palabra, una frase y un medio opcional.
     */
    public function up(): void
    {
        Schema::create('escenas_proceso', function (Blueprint $table) {
            $table->id();
            $table->string('palabra', 60);
            $table->string('frase', 240);
            $table->foreignId('archivo_medio_id')->nullable()->constrained('archivos_medios')->restrictOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('visible')->default(true);
            $table->timestamps();

            $table->index(['visible', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escenas_proceso');
    }
};
