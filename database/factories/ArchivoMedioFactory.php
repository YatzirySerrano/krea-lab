<?php

namespace Database\Factories;

use App\Enums\TipoMultimedia;
use App\Models\ArchivoMedio;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ArchivoMedio>
 */
class ArchivoMedioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $carpeta = 'contenido/medios/'.Str::uuid()->toString();

        return [
            'tipo' => TipoMultimedia::Imagen,
            'nombre_original' => 'foto.jpg',
            'mime' => 'image/jpeg',
            'tamano_bytes' => 120_000,
            'ruta' => $carpeta.'/960.webp',
            'variantes' => [
                ['ancho' => 480, 'ruta' => $carpeta.'/480.webp'],
                ['ancho' => 960, 'ruta' => $carpeta.'/960.webp'],
            ],
            'ancho' => 960,
            'alto' => 640,
            'texto_alternativo' => 'Pieza impresa en 3D sobre una mesa de trabajo',
            'es_decorativa' => false,
            'foco_x' => 50,
            'foco_y' => 50,
        ];
    }

    public function video(): static
    {
        return $this->state(fn () => [
            'tipo' => TipoMultimedia::Video,
            'nombre_original' => 'video.mp4',
            'mime' => 'video/mp4',
            'ruta' => 'contenido/medios/'.Str::uuid()->toString().'/video.mp4',
            'variantes' => null,
            'ancho' => null,
            'alto' => null,
        ]);
    }
}
