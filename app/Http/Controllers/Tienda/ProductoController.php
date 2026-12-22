<?php

namespace App\Http\Controllers\Tienda;

use App\Enums\TipoPagina;
use App\Http\Controllers\Controller;
use App\Models\Atributo;
use App\Models\MultimediaProducto;
use App\Models\OpcionPersonalizacion;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Models\ValorAtributo;
use App\Models\ValorOpcionPersonalizacion;
use App\Models\VarianteProducto;
use App\Services\Contenido\ConstructorSeo;
use App\Services\Contenido\SerializadorContenido;
use App\Services\Contenido\SerializadorMedios;
use App\Services\Tienda\CatalogoPublico;
use App\Services\Tienda\PresentadorProductos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Detalle público de un producto publicado. Solo datos de venta: sin costos, márgenes ni existencias.
 *
 * El área de compra queda preparada (variantes resueltas, opciones de personalización) para el bloque de
 * comercio (carrito); aquí no hay botones de compra. «Solicitar cotización» solo aparece si existe una
 * página de contacto publicada.
 */
class ProductoController extends Controller
{
    /** Slug de la página institucional usada como destino de «Solicitar cotización». */
    public const string SLUG_CONTACTO = 'contacto';

    public function __construct(
        private readonly PresentadorProductos $presentador,
        private readonly CatalogoPublico $catalogo,
        private readonly SerializadorMedios $medios,
        private readonly ConstructorSeo $seo,
        private readonly SerializadorContenido $contenido,
    ) {}

    public function show(string $slug): Response
    {
        /** @var Producto $producto */
        $producto = $this->presentador->consultaPublica()
            ->where('slug', $slug)
            ->with([
                'atributos' => fn (BelongsToMany $consulta) => $consulta->orderBy('atributo_producto.orden'),
                'atributos.valores',
                'opcionesPersonalizacion' => fn (HasMany $consulta) => $consulta->where('activo', true)->orderBy('orden')->with(['valores' => fn (HasMany $v) => $v->orderBy('orden')]),
            ])
            ->firstOrFail();

        // Sobre la colección ya filtrada (variantes activas); un `with('variantes.…')` reemplazaría esa restricción.
        $producto->variantes->load('valoresAtributo:id,atributo_id,valor,slug,color_hex');

        $galeria = MultimediaProducto::query()->where('producto_id', $producto->id)->orderByDesc('es_principal')->orderBy('orden')->get();
        $this->presentador->precargarExistencias([$producto]);

        [$precio] = $this->presentador->precio($producto);
        $disponibilidad = $this->presentador->disponibilidadProducto($producto);
        $predeterminada = $producto->variantes->first();
        $url = route('tienda.productos.show', $producto->slug);

        $valoresUsados = $producto->variantes->flatMap(fn (VarianteProducto $variante) => $variante->valoresAtributo->pluck('id'))->unique()->all();

        $migas = [['nombre' => 'Inicio', 'url' => route('home')], ['nombre' => 'Catálogo', 'url' => route('tienda.catalogo')]];
        $categoriaVisible = $producto->categoria !== null ? $this->catalogo->categoriaVisible($producto->categoria->slug) : null;

        if ($categoriaVisible !== null) {
            foreach ($this->catalogo->rutaCategoria($categoriaVisible) as $nivel) {
                $migas[] = ['nombre' => $nivel->nombre, 'url' => route('tienda.categorias.show', $nivel->slug)];
            }
        }

        $migas[] = ['nombre' => $producto->nombre, 'url' => $url];

        $elementosGaleria = array_values($galeria->map(fn (MultimediaProducto $multimedia): array => [
            'id' => $multimedia->id,
            'varianteId' => $multimedia->variante_producto_id,
            'medio' => $this->medios->desdeMultimediaProducto($multimedia, $producto->nombre),
            'incrustado' => $multimedia->ruta === null && $multimedia->url_externa !== null ? $this->urlIncrustada($multimedia->url_externa) : null,
        ])->filter(fn (array $elemento): bool => $elemento['medio']['url'] !== '')->all());

        $imagenes = array_values(array_map(fn (array $elemento): string => $elemento['medio']['url'], array_filter($elementosGaleria, fn (array $elemento): bool => $elemento['medio']['tipo'] === 'imagen')));

        return Inertia::render('tienda/productos/Show', [
            'producto' => [
                'id' => $producto->id,
                'slug' => $producto->slug,
                'nombre' => $producto->nombre,
                'url' => $url,
                'sku' => $predeterminada?->sku,
                'descripcionCorta' => $producto->descripcion_corta,
                'descripcion' => $producto->descripcion,
                'instruccionesCuidado' => $producto->instrucciones_cuidado,
                'condicionesEnvio' => $producto->condiciones_envio,
                'diasFabricacion' => $producto->dias_fabricacion,
                'requiereAprobacionDiseno' => $producto->requiere_aprobacion_diseno,
                'personalizable' => $this->presentador->esPersonalizable($producto),
                'precioIncluyeImpuestos' => $producto->precio_incluye_impuestos,
                'disponibilidad' => $disponibilidad,
                'categoria' => $categoriaVisible !== null ? ['nombre' => $categoriaVisible->nombre, 'url' => route('tienda.categorias.show', $categoriaVisible->slug)] : null,
                'galeria' => $elementosGaleria,
                'atributos' => array_values($producto->atributos->map(fn (Atributo $atributo): array => [
                    'id' => $atributo->id,
                    'slug' => $atributo->slug,
                    'nombre' => $atributo->nombre,
                    'tipo' => $atributo->tipo->value,
                    'valores' => array_values($atributo->valores
                        ->filter(fn (ValorAtributo $valor): bool => in_array($valor->id, $valoresUsados, true))
                        ->sortBy('orden')
                        ->map(fn (ValorAtributo $valor): array => ['id' => $valor->id, 'valor' => $valor->valor, 'slug' => $valor->slug, 'colorHex' => $valor->color_hex])
                        ->all()),
                ])->filter(fn (array $atributo): bool => $atributo['valores'] !== [])->all()),
                'variantes' => array_values($producto->variantes->map(fn (VarianteProducto $variante): array => [
                    'id' => $variante->id,
                    'sku' => $variante->sku,
                    'nombre' => $variante->nombre,
                    'precioCentavos' => $variante->precio_centavos > 0 ? $variante->precio_centavos : null,
                    'precioAnteriorCentavos' => $this->presentador->precioAnterior($variante),
                    'sujetoACotizacion' => $variante->precio_centavos <= 0,
                    'disponibilidad' => $this->presentador->disponibilidadVariante($producto, $variante),
                    'esPredeterminada' => $variante->es_predeterminada,
                    'valores' => array_values($variante->valoresAtributo->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
                    'dimensiones' => [
                        'largoMm' => $variante->largo_mm,
                        'anchoMm' => $variante->ancho_mm,
                        'altoMm' => $variante->alto_mm,
                        'pesoGramos' => $variante->peso_gramos,
                    ],
                ])->all()),
                'opcionesPersonalizacion' => array_values($producto->opcionesPersonalizacion->map(fn (OpcionPersonalizacion $opcion): array => [
                    'id' => $opcion->id,
                    'etiqueta' => $opcion->etiqueta,
                    'tipo' => $opcion->tipo->value,
                    'esObligatoria' => $opcion->es_obligatoria,
                    'maxCaracteres' => $opcion->max_caracteres,
                    'cargoAdicionalCentavos' => $opcion->costo_adicional_centavos,
                    'diasAdicionales' => $opcion->dias_adicionales,
                    'instrucciones' => $opcion->instrucciones,
                    'valores' => array_values($opcion->valores->map(fn (ValorOpcionPersonalizacion $valor): array => [
                        'id' => $valor->id,
                        'valor' => $valor->valor,
                        'colorHex' => $valor->color_hex,
                        'cargoAdicionalCentavos' => $valor->costo_adicional_centavos,
                    ])->all()),
                ])->all()),
            ],
            'relacionados' => $this->relacionados($producto),
            'cotizacionUrl' => $this->urlCotizacion(),
            'migas' => $migas,
            'seo' => $this->seo->meta(
                titulo: $producto->seo_titulo ?? $producto->nombre,
                descripcion: $producto->seo_descripcion ?? $producto->descripcion_corta ?? $producto->descripcion,
                canonica: $url,
                imagen: $imagenes[0] ?? null,
                datosEstructurados: [
                    $this->seo->producto($producto->nombre, $producto->descripcion_corta ?? $producto->descripcion, $predeterminada?->sku, $imagenes, $url, $precio, $disponibilidad),
                    $this->seo->migas($migas),
                ],
            ),
        ]);
    }

    /**
     * Misma categoría primero; si no alcanza, comparte colección. Máximo 8.
     *
     * @return list<array<string, mixed>>
     */
    private function relacionados(Producto $producto): array
    {
        $colecciones = $producto->colecciones()->pluck('colecciones.id')->all();

        $relacionados = $this->presentador->consultaPublica()
            ->whereKeyNot($producto->id)
            ->where(fn (Builder $q) => $q
                ->when($producto->categoria_producto_id !== null, fn (Builder $c) => $c->where('categoria_producto_id', $producto->categoria_producto_id))
                ->when($colecciones !== [], fn (Builder $c) => $c->orWhereHas('colecciones', fn (Builder $col) => $col->whereIn('colecciones.id', $colecciones)))
                ->when($producto->categoria_producto_id === null && $colecciones === [], fn (Builder $c) => $c->whereRaw('1 = 0')))
            ->orderByDesc('destacado')->orderBy('orden')->orderByDesc('publicado_en')
            ->limit(8)
            ->get();

        return $this->presentador->tarjetas($relacionados);
    }

    private function urlCotizacion(): ?string
    {
        $contacto = PaginaContenido::query()->publicadas()->where('slug', self::SLUG_CONTACTO)->whereIn('tipo', [TipoPagina::Institucional, TipoPagina::Servicio])->first();

        return $contacto !== null ? $this->contenido->urlPublica($contacto) : null;
    }

    /**
     * URL de reproductor incrustado para YouTube/Vimeo (dominios ya validados al registrar el video).
     */
    private function urlIncrustada(string $url): ?string
    {
        $partes = parse_url($url);
        $host = strtolower($partes['host'] ?? '');
        $ruta = $partes['path'] ?? '';
        parse_str($partes['query'] ?? '', $consulta);

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            $id = is_string($consulta['v'] ?? null) ? $consulta['v'] : (preg_match('#^/(?:embed|shorts)/([\w-]{6,20})#', $ruta, $m) === 1 ? $m[1] : null);
        } elseif ($host === 'youtu.be') {
            $id = preg_match('#^/([\w-]{6,20})#', $ruta, $m) === 1 ? $m[1] : null;
        } elseif (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true)) {
            return preg_match('#/(\d{5,12})#', $ruta, $m) === 1 ? "https://player.vimeo.com/video/{$m[1]}" : null;
        } else {
            return null;
        }

        return is_string($id) && preg_match('/^[\w-]{6,20}$/', $id) === 1 ? "https://www.youtube-nocookie.com/embed/{$id}" : null;
    }
}
