<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Línea de tiempo inmutable de devoluciones, reclamaciones de garantía y cotizaciones. `visible_cliente` marca lo
     * que el portal puede mostrar; `ip` se guarda en respuestas del cliente (aceptación o rechazo de cotizaciones).
     */
    public function up(): void
    {
        Schema::create('eventos_posventa', function (Blueprint $table) {
            $table->id();
            $table->string('entidad_type', 60);
            $table->unsignedBigInteger('entidad_id');
            $table->string('tipo', 40);
            $table->string('estado_anterior', 30)->nullable();
            $table->string('estado_nuevo', 30)->nullable();
            $table->string('descripcion', 500);
            $table->boolean('visible_cliente')->default(false);
            $table->json('datos')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('ocurrio_en')->useCurrent();

            $table->index(['entidad_type', 'entidad_id', 'id']);
        });

        EsquemaFinanciero::soloInsercion('eventos_posventa');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eventos_posventa');
    }
};
