<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Solicitudes internas de compra: borrador → enviada → aprobada/rechazada → convertida (en orden de compra).
     * No llevan precios: los precios de adquisición nacen en la cotización o en la orden.
     */
    public function up(): void
    {
        Schema::create('solicitudes_compra', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->string('estado', 20)->default('borrador')->index();
            $table->date('fecha_requerida')->nullable();
            $table->text('justificacion')->nullable();
            $table->string('motivo_rechazo', 500)->nullable();
            $table->foreignId('solicitada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('enviada_en')->nullable();
            $table->foreignId('revisada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisada_en')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes_compra');
    }
};
