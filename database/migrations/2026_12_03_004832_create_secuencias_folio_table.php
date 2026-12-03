<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Series de folios configurables. Se incrementan con bloqueo de fila (ver App\Services\Folios\GeneradorFolios).
     */
    public function up(): void
    {
        Schema::create('secuencias_folio', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 60)->unique();
            $table->string('nombre', 120);
            $table->string('prefijo', 20)->default('');
            $table->unsignedBigInteger('siguiente_numero')->default(1);
            $table->unsignedTinyInteger('longitud')->default(6);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('secuencias_folio');
    }
};
