<?php

use App\Services\Finanzas\EsquemaFinanciero;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Evidencia fotográfica de devoluciones y reclamaciones de garantía, en el disco privado `local`. El nombre en
     * disco es aleatorio; la descarga pasa siempre por autorización.
     */
    public function up(): void
    {
        Schema::create('evidencias_posventa', function (Blueprint $table) {
            $table->id();
            $table->string('evidenciable_type', 60);
            $table->unsignedBigInteger('evidenciable_id');
            $table->string('ruta', 255);
            $table->string('nombre_original', 160);
            $table->string('tipo_mime', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->foreignId('subido_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['evidenciable_type', 'evidenciable_id']);
        });

        EsquemaFinanciero::soloInsercion('evidencias_posventa');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evidencias_posventa');
    }
};
