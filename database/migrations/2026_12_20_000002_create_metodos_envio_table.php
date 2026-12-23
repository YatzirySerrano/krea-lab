<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Métodos de envío ofrecidos en el checkout, administrados en el ERP. Sin registros iniciales: un método de
     * paquetería sin tarifa aplicable no se ofrece. `envio_gratis_desde_centavos`: umbral del importe de productos
     * (con impuestos) a partir del cual el envío no se cobra. El costo se cobra como línea `envio` con impuesto incluido.
     */
    public function up(): void
    {
        Schema::create('metodos_envio', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('clave', 40)->unique();
            $table->string('tipo', 30);
            $table->string('descripcion', 500)->nullable();
            $table->text('instrucciones')->nullable();
            $table->unsignedBigInteger('envio_gratis_desde_centavos')->nullable();
            $table->foreignId('impuesto_id')->nullable()->constrained('impuestos')->restrictOnDelete();
            $table->boolean('activo')->default(false)->index();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('metodos_envio');
    }
};
