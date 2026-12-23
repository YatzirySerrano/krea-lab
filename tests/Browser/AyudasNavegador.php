<?php

use App\Actions\Contenido\PublicarPagina;
use App\Enums\SuperficieSeccion;
use App\Enums\TipoPagina;
use App\Enums\TipoSeccion;
use App\Models\Banner;
use App\Models\Coleccion;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Models\SeccionContenido;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Support\Permisos\CatalogoPermisos;

/*
| Escenarios compartidos de las pruebas de navegador de la experiencia pública (accesibilidad y capturas).
| Datos de fábrica: ningún texto comercial real.
*/

if (! function_exists('tiendaDePrueba')) {
    /**
     * Tienda con contenido de fábrica: inicio con hero, anuncios, producto, colección y página institucional.
     *
     * @return array{producto: Producto, coleccion: Coleccion, pagina: PaginaContenido}
     */
    function tiendaDePrueba(int $anuncios = 1): array
    {
        $editor = User::factory()->create();

        // El inicio puede existir ya (estructura sembrada): se reutiliza con secciones propias.
        $inicio = PaginaContenido::query()->where('tipo', TipoPagina::Inicio)->first()
            ?? PaginaContenido::factory()->inicio()->create();
        $inicio->secciones()->delete();
        SeccionContenido::factory()->for($inicio, 'pagina')->create([
            'tipo' => TipoSeccion::Hero,
            'variante' => 'tipografico',
            'superficie' => SuperficieSeccion::Marino,
            'efectos' => ['revelado' => true, 'parallax' => false, 'escena3d' => true],
            'datos' => ['titular' => 'Titular de prueba', 'subtitulo' => 'Subtítulo de prueba', 'eslogan' => null, 'cta_primario' => null, 'cta_secundario' => null, 'medio_respaldo_id' => null],
        ]);
        SeccionContenido::factory()->textoLargo()->for($inicio, 'pagina')->create(['orden' => 1]);
        app(PublicarPagina::class)->publicar($inicio, $editor);

        $pagina = PaginaContenido::factory()->create(['slug' => 'pagina-de-prueba', 'titulo' => 'Página de prueba']);
        SeccionContenido::factory()->textoLargo()->for($pagina, 'pagina')->create();
        app(PublicarPagina::class)->publicar($pagina, $editor);

        foreach (range(1, $anuncios) as $numero) {
            Banner::factory()->create(['texto' => "Anuncio de prueba {$numero}", 'orden' => $numero]);
        }

        $producto = Producto::factory()->publicado()->create(['nombre' => 'Producto de prueba', 'slug' => 'producto-de-prueba']);
        VarianteProducto::factory()->create(['producto_id' => $producto->id, 'precio_centavos' => 25000]);
        $coleccion = Coleccion::factory()->create(['nombre' => 'Colección de prueba', 'slug' => 'coleccion-de-prueba']);
        $coleccion->productos()->attach($producto->id);

        return ['producto' => $producto, 'coleccion' => $coleccion, 'pagina' => $pagina->refresh()];
    }

    function clienteDePrueba(): User
    {
        $cliente = User::factory()->create(['name' => 'Cliente de prueba']);
        $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

        return $cliente;
    }
}
