<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clientes (personas o empresas). Un cliente puede existir sin cuenta (punto de venta, invitado). Campos fiscales opcionales de preparación (FINANCIAL_RULES §12), sin validación fiscal.
     */
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('tipo_persona', 20)->default('persona');
            $table->string('nombre', 160);
            $table->string('correo', 160)->nullable()->index();
            $table->string('telefono', 30)->nullable();
            $table->string('rfc', 13)->nullable()->index();
            $table->string('razon_social', 250)->nullable();
            $table->string('regimen_fiscal', 10)->nullable();
            $table->string('codigo_postal_fiscal', 5)->nullable();
            $table->string('uso_cfdi', 10)->nullable();
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->foreignId('creado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
