<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuentas de dinero. Saldo = saldo_inicial + Σ movimientos_financieros (nunca columna editable).
     */
    public function up(): void
    {
        Schema::create('cuentas_financieras', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->string('tipo', 20)->index();
            $table->string('moneda', 3)->default('MXN');
            $table->string('banco', 100)->nullable();
            $table->string('ultimos_digitos', 4)->nullable();
            $table->bigInteger('saldo_inicial_centavos')->default(0);
            $table->date('fecha_saldo_inicial');
            $table->boolean('activa')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cuentas_financieras');
    }
};
