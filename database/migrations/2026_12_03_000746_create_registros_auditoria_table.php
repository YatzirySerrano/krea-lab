<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora inmutable de auditoría. No se actualiza ni se elimina desde la aplicación.
     *
     * `usuario_id` no lleva llave foránea: un ON DELETE SET NULL sería una modificación de la bitácora
     * y la evidencia debe sobrevivir a la eliminación de cuentas (se conserva `usuario_nombre`).
     * Los triggers rechazan UPDATE y DELETE incluso desde consultas directas. En MySQL, crear triggers con
     * binlog activo requiere privilegio TRIGGER y SUPER o `log_bin_trust_function_creators=1` (ver DEPLOYMENT.md).
     */
    public function up(): void
    {
        Schema::create('registros_auditoria', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id')->nullable()->index();
            $table->string('usuario_nombre')->nullable();
            $table->string('accion', 60);
            $table->string('modulo', 60);
            $table->string('entidad_tipo', 120)->nullable();
            $table->string('entidad_id', 64)->nullable();
            $table->string('descripcion')->nullable();
            $table->json('valores_anteriores')->nullable();
            $table->json('valores_nuevos')->nullable();
            $table->json('contexto')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->string('direccion_ip', 45)->nullable();
            $table->string('agente_usuario', 500)->nullable();
            $table->uuid('id_correlacion')->nullable();
            $table->string('origen', 20)->default('web');
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['modulo', 'accion']);
            $table->index(['entidad_tipo', 'entidad_id']);
            $table->index('id_correlacion');
        });

        $this->crearTriggersDeInmutabilidad();
    }

    private function crearTriggersDeInmutabilidad(): void
    {
        $mensaje = 'Los registros de auditoria son inmutables';

        foreach (['UPDATE' => 'registros_auditoria_sin_actualizar', 'DELETE' => 'registros_auditoria_sin_eliminar'] as $operacion => $nombre) {
            match (DB::getDriverName()) {
                'mysql', 'mariadb' => DB::unprepared(
                    "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON registros_auditoria FOR EACH ROW "
                    ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensaje}'"
                ),
                'sqlite' => DB::unprepared(
                    "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON registros_auditoria "
                    ."BEGIN SELECT RAISE(ABORT, '{$mensaje}'); END"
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
        Schema::dropIfExists('registros_auditoria');
    }
};
