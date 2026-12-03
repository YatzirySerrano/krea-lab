<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Productos comerciales. Todo producto tiene al menos una variante (la predeterminada), que lleva precio y SKU.
     * Los productos no se eliminan: se archivan (estado) y, si no tienen historial, se pueden eliminar lógicamente.
     */
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_producto_id')->nullable()->constrained('categorias_productos')->restrictOnDelete();
            $table->foreignId('impuesto_id')->nullable()->constrained('impuestos')->restrictOnDelete();
            $table->string('nombre', 160);
            $table->string('slug', 180)->unique();
            $table->string('tipo', 30)->index();
            $table->string('estado', 20)->default('borrador')->index();
            $table->string('descripcion_corta', 300)->nullable();
            $table->text('descripcion')->nullable();
            $table->text('instrucciones_cuidado')->nullable();
            $table->text('condiciones_envio')->nullable();
            $table->boolean('precio_incluye_impuestos')->default(true);
            $table->unsignedSmallInteger('dias_fabricacion')->nullable();
            $table->boolean('requiere_aprobacion_diseno')->default(false);
            $table->boolean('destacado')->default(false)->index();
            $table->unsignedInteger('orden')->default(0);
            $table->string('seo_titulo', 70)->nullable();
            $table->string('seo_descripcion', 170)->nullable();
            $table->timestamp('publicado_en')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
