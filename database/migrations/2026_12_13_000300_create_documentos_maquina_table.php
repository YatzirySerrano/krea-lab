<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Manuales, facturas y garantías de una máquina. El archivo vive en el disco privado `local`;
     * solo se descarga por una ruta autorizada.
     */
    public function up(): void
    {
        Schema::create('documentos_maquina', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maquina_id')->constrained('maquinas')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->string('nombre', 160);
            $table->string('ruta', 255);
            $table->string('nombre_original', 255);
            $table->string('tipo_mime', 120);
            $table->unsignedBigInteger('tamano_bytes');
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_maquina');
    }
};
