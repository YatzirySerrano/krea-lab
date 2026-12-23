<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora inmutable de inventario: fuente auditable de las existencias.
     * `cantidad` con signo; `saldo_resultante` y `costo_promedio_resultante` permiten reconstruir la historia.
     * `clave_idempotencia` única evita duplicar movimientos ante reintentos.
     *
     * `periodo_financiero_id`: mes comercial del movimiento, validado abierto por `AsegurarPeriodoAbierto` dentro de
     * `ServicioInventario::registrar()`. Sin llave foránea porque `periodos_financieros` se crea después
     * (2026_12_10_*); la integridad la garantiza el servicio, único escritor de esta tabla.
     */
    public function up(): void
    {
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_inventario_id')->constrained('articulos_inventario')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('ubicacion_almacen_id')->nullable()->constrained('ubicaciones_almacen')->restrictOnDelete();
            $table->foreignId('lote_inventario_id')->nullable()->constrained('lotes_inventario')->restrictOnDelete();
            $table->string('tipo', 40)->index();
            $table->decimal('cantidad', 14, 4);
            $table->decimal('costo_unitario', 18, 6);
            $table->bigInteger('costo_total_centavos');
            $table->decimal('saldo_resultante', 14, 4);
            $table->decimal('costo_promedio_resultante', 18, 6);
            $table->nullableMorphs('origen');
            $table->uuid('grupo')->nullable()->index();
            $table->string('clave_idempotencia', 120)->nullable()->unique();
            $table->string('motivo', 500)->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable()->index();
            $table->unsignedBigInteger('periodo_financiero_id')->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['articulo_inventario_id', 'almacen_id', 'id'], 'movimientos_inventario_kardex_index');
        });

        $this->crearTriggersDeInmutabilidad();
    }

    /**
     * Rechaza UPDATE y DELETE también en consultas directas (las correcciones son movimientos compensatorios).
     */
    private function crearTriggersDeInmutabilidad(): void
    {
        foreach (['UPDATE' => 'movimientos_inventario_sin_actualizar', 'DELETE' => 'movimientos_inventario_sin_eliminar'] as $operacion => $nombre) {
            match (DB::getDriverName()) {
                'mysql', 'mariadb' => DB::unprepared(
                    "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON movimientos_inventario FOR EACH ROW "
                    ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registro inmutable'"
                ),
                'sqlite' => DB::unprepared(
                    "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON movimientos_inventario BEGIN SELECT RAISE(ABORT, 'Registro inmutable'); END"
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
        Schema::dropIfExists('movimientos_inventario');
    }
};
