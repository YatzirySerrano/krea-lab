<?php

namespace Database\Seeders;

use App\Actions\Contenido\PublicarContenidoInicial;
use Illuminate\Database\Seeder;

/**
 * Solo desarrollo local: publica el contenido inicial del sitio con las mismas reglas de no sobrescritura que
 * `php artisan krea:publicar-contenido-inicial` (que es la vía para otros entornos, a decisión del propietario).
 */
class ContenidoInicialSeeder extends Seeder
{
    public function run(PublicarContenidoInicial $publicar): void
    {
        $publicar->ejecutar();
    }
}
