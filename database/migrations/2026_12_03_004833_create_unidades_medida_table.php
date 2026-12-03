<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Unidades de medida. `factor_base` convierte a la unidad base de su magnitud (p. ej. kg = 1000 g).
     */
    public function up(): void
    {
        Schema::create('unidades_medida', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60);
            $table->string('clave', 20)->unique();
            $table->string('magnitud', 20)->index();
            $table->decimal('factor_base', 18, 6)->default(1);
            $table->unsignedTinyInteger('decimales')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unidades_medida');
    }
};
