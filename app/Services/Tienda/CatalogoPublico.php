<?php

namespace App\Services\Tienda;

use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Models\Atributo;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\Producto;
use App\Models\ValorAtributo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as ConsultaBase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas del catálogo público: búsqueda, filtros, ordenamiento, paginación y facetas.
 *
 * Solo productos `publicado`, variantes activas y categorías/colecciones visibles. Nunca expone costos.
 *
 * @phpstan-type Filtros array{q: string|null, categoria: string|null, coleccion: string|null, atributos: array<string, list<string>>, disponibilidad: string|null, precio_min: int|null, precio_max: int|null, personalizable: bool, orden: string}
 * @phpstan-type NodoCategoria array{id: int, nombre: string, slug: string, url: string, hijas: list<array{id: int, nombre: string, slug: string, url: string, hijas: list<mixed>}>}
 */
class CatalogoPublico
{
    public const array ORDENES = ['relevancia', 'novedades', 'precio_asc', 'precio_desc'];

    public const int POR_PAGINA = 24;

    /** @var Collection<int, CategoriaProducto>|null */
    private ?Collection $categoriasVisibles = null;

    public function __construct(private readonly PresentadorProductos $presentador) {}

    /**
     * @param  Filtros  $filtros
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function buscar(array $filtros): LengthAwarePaginator
    {
        // `consultaPublica()` ya selecciona `productos.*` (por `withExists`); aquí solo se agrega el precio mínimo.
        $consulta = $this->presentador->consultaPublica()
            ->selectSub($this->subconsultaPrecioMinimo(), 'precio_minimo');

        $this->aplicarFiltros($consulta, $filtros);
        $this->ordenar($consulta, $filtros);

        $pagina = $consulta->paginate(self::POR_PAGINA)->withQueryString();
        /** @var \Illuminate\Database\Eloquent\Collection<int, Producto> $productos */
        $productos = $pagina->getCollection();
        $tarjetas = $this->presentador->tarjetas($productos);

        /** @var LengthAwarePaginator<int, array<string, mixed>> $resultado */
        $resultado = $pagina->setCollection(collect($tarjetas));

        return $resultado;
    }

    /**
     * @param  Builder<Producto>  $consulta
     * @param  Filtros  $filtros
     */
    public function aplicarFiltros(Builder $consulta, array $filtros): void
    {
        if ($filtros['q'] !== null && $filtros['q'] !== '') {
            $patron = '%'.addcslashes($filtros['q'], '%_\\').'%';
            $consulta->where(fn (Builder $q) => $q
                ->where('productos.nombre', 'like', $patron)
                ->orWhere('productos.descripcion_corta', 'like', $patron)
                ->orWhereHas('variantes', fn (Builder $v) => $v->where('activo', true)->where('sku', 'like', $patron))
                ->orWhereHas('categoria', fn (Builder $c) => $c->where('visible', true)->where('nombre', 'like', $patron)));
        }

        if ($filtros['categoria'] !== null) {
            $categoria = $this->categoriaVisible($filtros['categoria']);
            $consulta->whereIn('productos.categoria_producto_id', $categoria !== null ? $this->idsConDescendientes($categoria) : [0]);
        }

        if ($filtros['coleccion'] !== null) {
            $consulta->whereHas('colecciones', fn (Builder $c) => $c->where('colecciones.slug', $filtros['coleccion'])->where('colecciones.visible', true));
        }

        foreach ($filtros['atributos'] as $atributo => $valores) {
            if ($valores === []) {
                continue;
            }

            $consulta->whereHas('variantes', fn (Builder $v) => $v
                ->where('activo', true)
                ->whereHas('valoresAtributo', fn (Builder $va) => $va
                    ->whereIn('valores_atributo.slug', $valores)
                    ->whereHas('atributo', fn (Builder $a) => $a->where('slug', $atributo))));
        }

        if ($filtros['precio_min'] !== null || $filtros['precio_max'] !== null) {
            $consulta->whereHas('variantes', fn (Builder $v) => $v
                ->where('activo', true)
                ->where('precio_centavos', '>', 0)
                ->when($filtros['precio_min'] !== null, fn (Builder $q) => $q->where('precio_centavos', '>=', $filtros['precio_min'] * 100))
                ->when($filtros['precio_max'] !== null, fn (Builder $q) => $q->where('precio_centavos', '<=', $filtros['precio_max'] * 100)));
        }

        if ($filtros['personalizable']) {
            $consulta->where(fn (Builder $q) => $q
                ->where('productos.tipo', TipoProducto::Personalizable)
                ->orWhereHas('opcionesPersonalizacion', fn (Builder $o) => $o->where('activo', true)));
        }

        if ($filtros['disponibilidad'] === PresentadorProductos::EN_EXISTENCIA) {
            $consulta->whereIn('productos.id', $this->subconsultaConExistencias());
        } elseif ($filtros['disponibilidad'] === PresentadorProductos::BAJO_PEDIDO) {
            $consulta->where(fn (Builder $q) => $q
                ->whereIn('productos.tipo', [TipoProducto::BajoPedido->value, TipoProducto::Personalizable->value, TipoProducto::Servicio->value])
                ->orWhereHas('variantes', fn (Builder $v) => $v->where('activo', true)->whereNull('articulo_inventario_id')));
        }
    }

    /**
     * @param  Builder<Producto>  $consulta
     * @param  Filtros  $filtros
     */
    private function ordenar(Builder $consulta, array $filtros): void
    {
        match ($filtros['orden']) {
            'novedades' => $consulta->orderByDesc('productos.publicado_en'),
            'precio_asc' => $consulta->orderByRaw('CASE WHEN precio_minimo IS NULL THEN 1 ELSE 0 END')->orderBy('precio_minimo'),
            'precio_desc' => $consulta->orderByRaw('CASE WHEN precio_minimo IS NULL THEN 1 ELSE 0 END')->orderByDesc('precio_minimo'),
            default => $this->ordenarPorRelevancia($consulta, $filtros['q']),
        };

        $consulta->orderBy('productos.id');
    }

    /**
     * @param  Builder<Producto>  $consulta
     */
    private function ordenarPorRelevancia(Builder $consulta, ?string $texto): void
    {
        if ($texto !== null && $texto !== '') {
            $consulta->orderByRaw('CASE WHEN productos.nombre LIKE ? THEN 0 ELSE 1 END', [addcslashes($texto, '%_\\').'%']);
        }

        $consulta->orderByDesc('productos.destacado')->orderBy('productos.orden')->orderBy('productos.nombre');
    }

    private function subconsultaPrecioMinimo(): ConsultaBase
    {
        return DB::table('variantes_producto')
            ->selectRaw('MIN(precio_centavos)')
            ->whereColumn('variantes_producto.producto_id', 'productos.id')
            ->where('activo', true)
            ->where('precio_centavos', '>', 0)
            ->whereNull('deleted_at');
    }

    /**
     * Productos con al menos una variante activa cuyas existencias disponibles (todos los almacenes activos) sean > 0.
     */
    private function subconsultaConExistencias(): ConsultaBase
    {
        return DB::table('variantes_producto as v')
            ->join('articulos_inventario as ai', 'ai.id', '=', 'v.articulo_inventario_id')
            ->join('existencias as e', 'e.articulo_inventario_id', '=', 'v.articulo_inventario_id')
            ->join('almacenes as a', 'a.id', '=', 'e.almacen_id')
            ->where('v.activo', true)
            ->whereNull('v.deleted_at')
            ->where('ai.activo', true)
            ->where('a.activo', true)
            ->groupBy('v.producto_id', 'v.articulo_inventario_id')
            ->havingRaw('SUM(e.cantidad - e.cantidad_reservada) > 0')
            ->select('v.producto_id');
    }

    /**
     * Categorías visibles cuyo padre (y ancestros) también son visibles.
     *
     * @return Collection<int, CategoriaProducto>
     */
    public function categoriasVisibles(): Collection
    {
        if ($this->categoriasVisibles !== null) {
            return $this->categoriasVisibles;
        }

        $todas = CategoriaProducto::query()->orderBy('orden')->orderBy('nombre')->get(['id', 'categoria_padre_id', 'nombre', 'slug', 'descripcion', 'imagen_ruta', 'visible', 'seo_titulo', 'seo_descripcion'])->keyBy('id');

        $esVisible = function (CategoriaProducto $categoria) use ($todas): bool {
            $actual = $categoria;
            $visitadas = [];

            while ($actual !== null) {
                if (! $actual->visible || isset($visitadas[$actual->id])) {
                    return false;
                }

                $visitadas[$actual->id] = true;
                $actual = $actual->categoria_padre_id !== null ? $todas->get($actual->categoria_padre_id) : null;
            }

            return true;
        };

        return $this->categoriasVisibles = $todas->filter($esVisible);
    }

    public function categoriaVisible(string $slug): ?CategoriaProducto
    {
        return $this->categoriasVisibles()->first(fn (CategoriaProducto $categoria): bool => $categoria->slug === $slug);
    }

    /**
     * @return list<int>
     */
    public function idsConDescendientes(CategoriaProducto $raiz): array
    {
        $visibles = $this->categoriasVisibles();
        $ids = [$raiz->id];
        $pendientes = [$raiz->id];

        while ($pendientes !== []) {
            $padre = array_shift($pendientes);

            foreach ($visibles as $categoria) {
                if ($categoria->categoria_padre_id === $padre && ! in_array($categoria->id, $ids, true)) {
                    $ids[] = $categoria->id;
                    $pendientes[] = $categoria->id;
                }
            }
        }

        return $ids;
    }

    /**
     * Ancestros de una categoría (de la raíz a la categoría), para migas de pan.
     *
     * @return list<CategoriaProducto>
     */
    public function rutaCategoria(CategoriaProducto $categoria): array
    {
        $visibles = $this->categoriasVisibles();
        $ruta = [];
        $actual = $visibles->get($categoria->id);

        while ($actual !== null && count($ruta) < 20) {
            array_unshift($ruta, $actual);
            $actual = $actual->categoria_padre_id !== null ? $visibles->get($actual->categoria_padre_id) : null;
        }

        return $ruta;
    }

    /**
     * Árbol de categorías visibles para la navegación del catálogo.
     *
     * @return list<NodoCategoria>
     */
    public function arbolCategorias(): array
    {
        $visibles = $this->categoriasVisibles();
        $construir = function (?int $padre) use (&$construir, $visibles): array {
            return array_values($visibles
                ->filter(fn (CategoriaProducto $categoria): bool => $categoria->categoria_padre_id === $padre)
                ->map(fn (CategoriaProducto $categoria): array => [
                    'id' => $categoria->id,
                    'nombre' => $categoria->nombre,
                    'slug' => $categoria->slug,
                    'url' => route('tienda.categorias.show', $categoria->slug),
                    'hijas' => $construir($categoria->id),
                ])->all());
        };

        /** @var list<NodoCategoria> $arbol */
        $arbol = $construir(null);

        return $arbol;
    }

    /**
     * @return list<array{id: int, nombre: string, slug: string, url: string}>
     */
    public function coleccionesVisibles(): array
    {
        return array_values(Coleccion::query()->where('visible', true)->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre', 'slug'])
            ->map(fn (Coleccion $coleccion): array => [
                'id' => $coleccion->id,
                'nombre' => $coleccion->nombre,
                'slug' => $coleccion->slug,
                'url' => route('tienda.colecciones.show', $coleccion->slug),
            ])->all());
    }

    /**
     * Atributos y valores presentes en variantes activas de productos publicados.
     *
     * @return list<array{slug: string, nombre: string, tipo: string, valores: list<array{slug: string, valor: string, colorHex: string|null}>}>
     */
    public function facetasAtributos(): array
    {
        $valoresUsados = DB::table('valor_atributo_variante as vav')
            ->join('variantes_producto as v', 'v.id', '=', 'vav.variante_producto_id')
            ->join('productos as p', 'p.id', '=', 'v.producto_id')
            ->where('v.activo', true)
            ->whereNull('v.deleted_at')
            ->whereNull('p.deleted_at')
            ->where('p.estado', EstadoProducto::Publicado->value)
            ->distinct()
            ->pluck('vav.valor_atributo_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($valoresUsados === []) {
            return [];
        }

        return array_values(Atributo::query()
            ->whereHas('valores', fn (Builder $v) => $v->whereIn('id', $valoresUsados))
            ->with(['valores' => fn ($v) => $v->whereIn('id', $valoresUsados)->orderBy('orden')->orderBy('valor')])
            ->orderBy('orden')->orderBy('nombre')
            ->get()
            ->map(fn (Atributo $atributo): array => [
                'slug' => $atributo->slug,
                'nombre' => $atributo->nombre,
                'tipo' => $atributo->tipo->value,
                'valores' => array_values($atributo->valores->map(fn (ValorAtributo $valor): array => [
                    'slug' => $valor->slug,
                    'valor' => $valor->valor,
                    'colorHex' => $valor->color_hex,
                ])->all()),
            ])->all());
    }
}
