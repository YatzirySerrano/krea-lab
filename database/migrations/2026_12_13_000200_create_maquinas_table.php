<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Máquinas del taller. Se dan de baja (estado `baja`), nunca se eliminan.
     * `horometro_horas` = `horometro_inicial_horas` + Σ minutos de usos vigentes / 60 (lo mantiene RegistrarUsoMaquina).
     * Costos en centavos; tarifa operativa por hora DECIMAL(18,6); potencia nominal en watts.
     * Responsable: `empleado_id` (personal del taller); `usuario_id` se conserva como usuario del ERP a cargo.
     */
    public function up(): void
    {
        Schema::create('maquinas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 160);
            $table->foreignId('tipo_maquina_id')->constrained('tipos_maquina')->restrictOnDelete();
            $table->string('marca', 120)->nullable();
            $table->string('modelo', 120)->nullable();
            $table->string('numero_serie', 120)->nullable();
            $table->date('fecha_adquisicion')->nullable();
            $table->unsignedBigInteger('costo_adquisicion_centavos')->nullable();
            $table->unsignedBigInteger('valor_residual_centavos')->nullable();
            $table->decimal('vida_util_horas', 14, 4)->nullable();
            $table->date('garantia_hasta')->nullable();
            $table->foreignId('almacen_id')->nullable()->constrained('almacenes')->restrictOnDelete();
            $table->string('ubicacion', 160)->nullable();
            $table->string('estado', 30)->default('operativa')->index();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->decimal('horometro_inicial_horas', 14, 4)->default(0);
            $table->decimal('horometro_horas', 14, 4)->default(0);
            $table->decimal('potencia_watts', 14, 4)->nullable();
            $table->decimal('factor_uso_potencia', 9, 6)->default(1);
            $table->decimal('costo_operativo_centavos_por_hora', 18, 6)->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maquinas');
    }
};
