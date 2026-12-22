<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Órdenes de compra. Importes en centavos calculados en el servidor. Se cancelan, no se eliminan.
     */
    public function up(): void
    {
        Schema::create('ordenes_compra', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('solicitud_compra_id')->nullable()->constrained('solicitudes_compra')->restrictOnDelete();
            $table->string('estado', 20)->default('borrador')->index();
            $table->date('fecha_emision');
            $table->date('fecha_esperada')->nullable();
            $table->unsignedBigInteger('subtotal_centavos')->default(0);
            $table->unsignedBigInteger('impuestos_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos')->default(0);
            $table->text('notas')->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->foreignId('creada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ordenes_compra');
    }
};
