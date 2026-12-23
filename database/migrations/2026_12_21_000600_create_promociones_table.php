<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Promociones (descuento porcentual o monto fijo) por alcance (todo el pedido, productos, categorías o
     * colecciones), con mínimo de compra, vigencia en UTC, límites de uso, acumulabilidad y canales. No se eliminan:
     * se desactivan.
     */
    public function up(): void
    {
        Schema::create('promociones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('descripcion', 500)->nullable();
            $table->string('tipo_descuento', 20);
            $table->decimal('porcentaje', 9, 4)->nullable();
            $table->unsignedBigInteger('monto_centavos')->nullable();
            $table->string('alcance', 20);
            $table->unsignedBigInteger('minimo_compra_centavos')->default(0);
            $table->timestamp('inicia_en');
            $table->timestamp('termina_en')->nullable();
            $table->unsignedInteger('limite_usos_total')->nullable();
            $table->unsignedInteger('limite_usos_por_cliente')->nullable();
            $table->boolean('acumulable')->default(false);
            $table->integer('prioridad')->default(0);
            $table->boolean('canal_tienda_en_linea')->default(false);
            $table->boolean('canal_punto_venta')->default(false);
            $table->boolean('requiere_cupon')->default(false);
            $table->boolean('activa')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['activa', 'inicia_en']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promociones');
    }
};
