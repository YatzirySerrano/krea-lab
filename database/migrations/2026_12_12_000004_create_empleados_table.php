<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Empleados. Un empleado puede existir sin cuenta (`usuario_id` nulo) y un usuario administrativo no es necesariamente empleado.
     * Los datos personales sensibles se guardan cifrados (cast `encrypted`, columnas TEXT) y no admiten búsqueda.
     * Una baja conserva el registro (estado `baja`, fecha y motivo); nunca se elimina.
     */
    public function up(): void
    {
        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->string('numero_empleado', 30)->unique();
            $table->string('nombres', 120);
            $table->string('apellidos', 160)->index();
            $table->string('correo_laboral')->nullable();
            $table->string('telefono_laboral', 30)->nullable();
            $table->foreignId('usuario_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->restrictOnDelete();
            $table->foreignId('puesto_id')->nullable()->constrained('puestos')->restrictOnDelete();
            $table->foreignId('jefe_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->foreignId('horario_trabajo_id')->nullable()->constrained('horarios_trabajo')->restrictOnDelete();
            $table->date('fecha_ingreso');
            $table->date('fecha_baja')->nullable();
            $table->string('motivo_baja', 500)->nullable();
            $table->string('estado', 20)->default('activo')->index();
            $table->text('curp')->nullable();
            $table->text('rfc')->nullable();
            $table->text('nss')->nullable();
            $table->text('fecha_nacimiento')->nullable();
            $table->text('domicilio')->nullable();
            $table->text('contacto_emergencia_nombre')->nullable();
            $table->text('contacto_emergencia_telefono')->nullable();
            $table->text('contacto_emergencia_parentesco')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['departamento_id', 'estado']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('empleados');
    }
};
