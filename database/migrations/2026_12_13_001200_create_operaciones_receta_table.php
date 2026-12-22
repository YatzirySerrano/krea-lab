<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Operaciones del proceso (impresión, grabado, corte, ensamble, acabado…). Tiempos en minutos por lote.
     * `tipo_maquina_id` NULL = operación manual. El cascade con la versión solo aplica a borradores.
     */
    public function up(): void
    {
        Schema::create('operaciones_receta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_receta_id')->constrained('versiones_receta')->cascadeOnDelete();
            $table->unsignedSmallInteger('secuencia');
            $table->string('nombre', 160);
            $table->foreignId('tipo_maquina_id')->nullable()->constrained('tipos_maquina')->restrictOnDelete();
            $table->foreignId('maquina_id')->nullable()->constrained('maquinas')->restrictOnDelete();
            $table->decimal('minutos_maquina', 14, 4)->default(0);
            $table->decimal('unidades_por_lote', 14, 4)->default(1);
            $table->decimal('minutos_preparacion', 14, 4)->default(0);
            $table->decimal('minutos_mano_obra', 14, 4)->default(0);
            $table->string('notas', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operaciones_receta');
    }
};
