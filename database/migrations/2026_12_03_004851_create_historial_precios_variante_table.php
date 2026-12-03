<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Histórico de precios y costos estimados. Solo inserción.
     */
    public function up(): void
    {
        Schema::create('historial_precios_variante', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variante_producto_id')->constrained('variantes_producto')->restrictOnDelete();
            $table->unsignedBigInteger('precio_anterior_centavos')->nullable();
            $table->unsignedBigInteger('precio_nuevo_centavos');
            $table->unsignedBigInteger('costo_estimado_anterior_centavos')->nullable();
            $table->unsignedBigInteger('costo_estimado_nuevo_centavos')->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable()->index();
            $table->string('motivo', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        $this->crearTriggersDeInmutabilidad();
    }

    /**
     * Rechaza UPDATE y DELETE también en consultas directas (las correcciones son movimientos compensatorios).
     */
    private function crearTriggersDeInmutabilidad(): void
    {
        foreach (['UPDATE' => 'historial_precios_variante_sin_actualizar', 'DELETE' => 'historial_precios_variante_sin_eliminar'] as $operacion => $nombre) {
            match (DB::getDriverName()) {
                'mysql', 'mariadb' => DB::unprepared(
                    "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON historial_precios_variante FOR EACH ROW "
                    ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registro inmutable'"
                ),
                'sqlite' => DB::unprepared(
                    "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON historial_precios_variante BEGIN SELECT RAISE(ABORT, 'Registro inmutable'); END"
                ),
                default => null,
            };
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('historial_precios_variante');
    }
};
