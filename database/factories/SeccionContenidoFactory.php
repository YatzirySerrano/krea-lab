<?php

namespace Database\Factories;

use App\Enums\SuperficieSeccion;
use App\Enums\TipoSeccion;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sección «llamado» válida por omisión.
 *
 * @extends Factory<SeccionContenido>
 */
class SeccionContenidoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pagina_contenido_id' => PaginaContenido::factory(),
            'tipo' => TipoSeccion::Llamado,
            'variante' => 'centrado',
            'ancla' => null,
            'superficie' => SuperficieSeccion::Crema,
            'efectos' => ['revelado' => true, 'parallax' => false],
            'datos' => ['titulo' => 'Cuéntanos tu idea', 'texto' => null, 'cta_primario' => null, 'cta_secundario' => null],
            'orden' => 0,
            'visible' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function textoLargo(array $datos = []): static
    {
        return $this->state(fn () => [
            'tipo' => TipoSeccion::TextoLargo,
            'variante' => 'angosto',
            'datos' => [...['titulo' => null, 'markdown' => 'Texto pendiente de redacción.'], ...$datos],
        ]);
    }
}
