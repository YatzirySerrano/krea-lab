<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cajas del punto de venta. Cada caja tiene su propia cuenta financiera de efectivo (única: el saldo de esa
     * cuenta es el efectivo del cajón) y descarga inventario de un almacén. Las cuentas de tarjeta (terminal externa)
     * y de transferencia son opcionales: sin ellas el método no está disponible en esa caja.
     */
    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('clave', 30)->unique();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('cuenta_efectivo_id')->unique()->constrained('cuentas_financieras')->restrictOnDelete();
            $table->foreignId('cuenta_tarjeta_id')->nullable()->constrained('cuentas_financieras')->restrictOnDelete();
            $table->foreignId('cuenta_transferencia_id')->nullable()->constrained('cuentas_financieras')->restrictOnDelete();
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
        Schema::dropIfExists('cajas');
    }
};
