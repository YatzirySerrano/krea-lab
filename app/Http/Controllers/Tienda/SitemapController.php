<?php

namespace App\Http\Controllers\Tienda;

use App\Enums\EstadoProducto;
use App\Http\Controllers\Controller;
use App\Models\Coleccion;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Services\Contenido\SerializadorContenido;
use App\Services\Tienda\CatalogoPublico;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * `sitemap.xml` dinámico y `robots.txt`.
 *
 * El sitemap incluye solo: páginas publicadas e indexables (las legales, únicamente aprobadas), productos
 * publicados, categorías visibles y colecciones visibles. `robots.txt` bloquea el ERP, el portal, el carrito,
 * el pago y las rutas privadas o de vista previa.
 */
class SitemapController extends Controller
{
    /** Rutas que nunca deben rastrearse. */
    public const array RUTAS_BLOQUEADAS = [
        '/admin', '/cuenta', '/carrito', '/checkout', '/pago', '/settings', '/dashboard',
        '/login', '/register', '/forgot-password', '/reset-password', '/two-factor-challenge',
        '/user', '/email', '/buscar',
    ];

    public function sitemap(SerializadorContenido $contenido, CatalogoPublico $catalogo): Response
    {
        $urls = [];

        foreach (PaginaContenido::query()->publicadas()->orderBy('id')->get() as $pagina) {
            if ($pagina->esIndexable()) {
                $urls[] = ['loc' => $contenido->urlPublica($pagina), 'lastmod' => $pagina->publicada_en];
            }
        }

        $urls[] = ['loc' => route('tienda.catalogo'), 'lastmod' => null];

        foreach ($catalogo->categoriasVisibles() as $categoria) {
            $urls[] = ['loc' => route('tienda.categorias.show', $categoria->slug), 'lastmod' => null];
        }

        foreach (Coleccion::query()->where('visible', true)->orderBy('id')->get(['slug', 'updated_at']) as $coleccion) {
            $urls[] = ['loc' => route('tienda.colecciones.show', $coleccion->slug), 'lastmod' => $coleccion->updated_at];
        }

        Producto::query()->where('estado', EstadoProducto::Publicado)->orderBy('id')->select(['id', 'slug', 'updated_at'])
            ->chunk(500, function ($productos) use (&$urls): void {
                foreach ($productos as $producto) {
                    $urls[] = ['loc' => route('tienda.productos.show', $producto->slug), 'lastmod' => $producto->updated_at];
                }
            });

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>';

            if ($url['lastmod'] instanceof Carbon) {
                $xml .= '<lastmod>'.$url['lastmod']->toAtomString().'</lastmod>';
            }

            $xml .= "</url>\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $lineas = ['User-agent: *'];

        foreach (self::RUTAS_BLOQUEADAS as $ruta) {
            $lineas[] = "Disallow: {$ruta}";
        }

        $lineas[] = '';
        $lineas[] = 'Sitemap: '.route('tienda.sitemap');

        return response(implode("\n", $lineas)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
