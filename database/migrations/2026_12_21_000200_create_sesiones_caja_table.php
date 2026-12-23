<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sesiones (turnos) de caja: apertura con fondo contado, corte con arqueo y cierre definitivo.
     *
     * `caja_abierta_id` y `usuario_abierto_id` solo tienen valor mientras la sesión está abierta; su índice único
     * garantiza en la base una sola sesión abierta por caja y por usuario. Una sesión cerrada no se reabre.
     */
    public function up(): void
    {
        Schema::create('sesiones_caja', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('caja_id')->constrained('cajas')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('abierta')->index();
            $table->foreignId('caja_abierta_id')->nullable()->unique()->constrained('cajas')->restrictOnDelete();
            $table->foreignId('usuario_abierto_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->timestamp('abierta_en')->index();
            $table->bigInteger('fondo_inicial_centavos');
            $table->bigInteger('saldo_apertura_centavos');
            $table->string('notas_apertura', 500)->nullable();
            $table->string('clave_apertura', 150)->unique();
            $table->timestamp('cerrada_en')->nullable();
            $table->foreignId('cerrada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->bigInteger('efectivo_esperado_centavos')->nullable();
            $table->bigInteger('efectivo_contado_centavos')->nullable();
            $table->bigInteger('diferencia_centavos')->nullable();
            $table->json('arqueo')->nullable();
            $table->string('notas_cierre', 500)->nullable();
            $table->string('clave_cierre', 150)->nullable()->unique();
            $table->timestamps();
        });

        EsquemaFinanciero::bloquearEliminacion('sesiones_caja');
        EsquemaFinanciero::protegerColumnas('sesiones_caja', ['caja_id', 'usuario_id', 'abierta_en', 'fondo_inicial_centavos', 'saldo_apertura_centavos']);
        EsquemaFinanciero::check(
            'sesiones_caja', 'sesiones_caja_estado_valido',
            "(estado = 'abierta' AND caja_abierta_id IS NOT NULL AND usuario_abierto_id IS NOT NULL AND cerrada_en IS NULL) OR (estado = 'cerrada' AND caja_abierta_id IS NULL AND usuario_abierto_id IS NULL AND cerrada_en IS NOT NULL)",
            ['estado', 'caja_abierta_id', 'usuario_abierto_id', 'cerrada_en'],
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sesiones_caja');
    }
};
