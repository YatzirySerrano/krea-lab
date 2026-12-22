<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Líneas de la nota de crédito; `cantidad` 0 en bonificaciones sin mercancía.
     */
    public function up(): void
    {
        Schema::create('lineas_nota_credito', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nota_credito_id')->constrained('notas_credito')->restrictOnDelete();
            $table->foreignId('linea_venta_id')->constrained('lineas_venta')->restrictOnDelete();
            $table->decimal('cantidad', 14, 4)->default(0);
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('impuesto_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->boolean('reingresa_inventario')->default(false);
            $table->boolean('revendible')->default(true);
            $table->timestamps();
        });

        EsquemaFinanciero::soloInsercion('lineas_nota_credito');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineas_nota_credito');
    }
};
