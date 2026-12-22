<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ubicaciones internas de un almacén (zona, estante, contenedor…). Su uso en existencias es opcional.
     */
    public function up(): void
    {
        Schema::create('ubicaciones_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->string('codigo', 30);
            $table->string('nombre', 100);
            $table->string('tipo', 20);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['almacen_id', 'codigo']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ubicaciones_almacen');
    }
};
