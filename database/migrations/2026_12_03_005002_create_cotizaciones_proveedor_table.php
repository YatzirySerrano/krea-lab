<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cotizaciones recibidas de proveedores (opcionalmente para una solicitud de compra). Se comparan, se selecciona
     * la ganadora y de ella se genera la orden de compra. Importes en centavos calculados en el servidor.
     * El archivo adjunto vive en el disco privado `local`; solo se descarga con autorización.
     */
    public function up(): void
    {
        Schema::create('cotizaciones_proveedor', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('solicitud_compra_id')->nullable()->constrained('solicitudes_compra')->restrictOnDelete();
            $table->foreignId('orden_compra_id')->nullable()->unique()->constrained('ordenes_compra')->restrictOnDelete();
            $table->string('estado', 20)->default('recibida')->index();
            $table->string('referencia_proveedor', 60)->nullable();
            $table->date('fecha_cotizacion');
            $table->date('vigente_hasta')->nullable();
            $table->unsignedSmallInteger('dias_entrega')->nullable();
            $table->text('condiciones')->nullable();
            $table->unsignedBigInteger('subtotal_centavos')->default(0);
            $table->unsignedBigInteger('impuestos_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos')->default(0);
            $table->string('archivo_ruta', 255)->nullable();
            $table->string('archivo_nombre', 255)->nullable();
            $table->string('archivo_tipo_mime', 100)->nullable();
            $table->unsignedInteger('archivo_tamano_bytes')->nullable();
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('seleccionada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('seleccionada_en')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cotizaciones_proveedor');
    }
};
