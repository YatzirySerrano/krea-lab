<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Proveedores. Las cuentas por pagar se gestionan en finanzas (documentos_saldo).
     */
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_comercial', 160);
            $table->string('razon_social', 200)->nullable();
            $table->string('rfc', 13)->nullable()->index();
            $table->string('correo')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('sitio_web')->nullable();
            $table->string('direccion', 500)->nullable();
            $table->text('condiciones_comerciales')->nullable();
            $table->unsignedSmallInteger('dias_credito')->nullable();
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proveedores');
    }
};
