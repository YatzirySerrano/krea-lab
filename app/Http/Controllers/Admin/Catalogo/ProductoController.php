<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\ArbolCategorias;
use App\Actions\Catalogo\GestionarComponentesPaquete;
use App\Actions\Catalogo\GestionarProductos;
use App\Actions\Catalogo\GestionarVariantes;
use App\Actions\Catalogo\Importe;
use App\Enums\EstadoProducto;
use App\Enums\TipoOpcionPersonalizacion;
use App\Enums\TipoProducto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\ActualizarProductoRequest;
use App\Http\Requests\Admin\Catalogo\CrearProductoRequest;
use App\Models\Atributo;
use App\Models\Coleccion;
use App\Models\HistorialPrecioVariante;
use App\Models\Impuesto;
use App\Models\MultimediaProducto;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\User;
use App\Models\ValorAtributo;
use App\Models\ValorOpcionPersonalizacion;
use App\Models\VarianteProducto;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Productos del catálogo: listado, alta, edición por secciones, ciclo de vida y duplicado.
 *
 * Los costos estimados solo se envían a quien tiene `catalogo.productos.consultar_costos`.
 */
class ProductoController extends Controller
{
    public function __construct(
        private readonly GestionarProductos $productos,
        private readonly GestionarVariantes $variantes,
        private readonly ArbolCategorias $arbol,
        private readonly GestionarComponentesPaquete $paquetes,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('catalogo.productos.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::enum(EstadoProducto::class)],
            'tipo' => ['nullable', Rule::enum(TipoProducto::class)],
            'coleccion' => ['nullable', 'integer'],
        ]);

        $productos = Producto::query()
            ->with(['categoria:id,nombre', 'variantes' => fn ($consulta) => $consulta->where('es_predeterminada', true)->select(['id', 'producto_id', 'sku'])])
            ->withCount('variantes')
            ->withMin(['variantes as precio_desde' => fn ($consulta) => $consulta->where('activo', true)], 'precio_centavos')
            ->when($filtros['buscar'] ?? null, fn (Builder $consulta, string $buscar) => $consulta->where(
                fn (Builder $consulta) => $consulta
                    ->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('slug', 'like', "%{$buscar}%")
                    ->orWhereHas('variantes', fn (Builder $variantes) => $variantes->where('sku', 'like', "%{$buscar}%")->orWhere('codigo_barras', $buscar)),
            ))
            ->when($filtros['categoria'] ?? null, fn (Builder $consulta, int|string $categoria) => $consulta->where('categoria_producto_id', $categoria))
            ->when($filtros['estado'] ?? null, fn (Builder $consulta, string $estado) => $consulta->where('estado', $estado))
            ->when($filtros['tipo'] ?? null, fn (Builder $consulta, string $tipo) => $consulta->where('tipo', $tipo))
            ->when($filtros['coleccion'] ?? null, fn (Builder $consulta, int|string $coleccion) => $consulta->whereHas('colecciones', fn (Builder $colecciones) => $colecciones->whereKey($coleccion)))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Producto $producto): array => [
                'id' => $producto->id,
                'nombre' => $producto->nombre,
                'sku' => $producto->variantes->first()?->sku,
                'categoria' => $producto->categoria?->nombre,
                'tipo' => $producto->tipo->etiqueta(),
                'estado' => $producto->estado->value,
                'estado_etiqueta' => $producto->estado->etiqueta(),
                'variantes' => (int) $producto->getAttribute('variantes_count'),
                'precio_desde_centavos' => is_numeric($producto->getAttribute('precio_desde')) ? (int) $producto->getAttribute('precio_desde') : null,
                'actualizado' => Formato::fechaHora($producto->updated_at),
            ]);

        return Inertia::render('admin/catalogo/productos/Index', [
            'productos' => $productos,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'categoria' => isset($filtros['categoria']) ? (string) $filtros['categoria'] : '',
                'estado' => $filtros['estado'] ?? '',
                'tipo' => $filtros['tipo'] ?? '',
                'coleccion' => isset($filtros['coleccion']) ? (string) $filtros['coleccion'] : '',
            ],
            'categorias' => $this->arbol->opciones(),
            'colecciones' => Coleccion::query()->orderBy('nombre')->get(['id', 'nombre']),
            'estados' => EstadoProducto::opciones(),
            'tipos' => TipoProducto::opciones(),
            'puedeCrear' => $request->user()?->can('catalogo.productos.crear') ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('catalogo.productos.crear');

        return Inertia::render('admin/catalogo/productos/Crear', [
            'categorias' => $this->arbol->opciones(),
            'tipos' => TipoProducto::opciones(),
            'permisos' => [
                'precios' => $request->user()?->can('catalogo.productos.editar_precios') ?? false,
                'costos' => $request->user()?->can('catalogo.productos.consultar_costos') ?? false,
            ],
        ]);
    }

    public function store(CrearProductoRequest $request): RedirectResponse
    {
        $producto = $this->productos->crear($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Producto «{$producto->nombre}» creado como borrador."]);

        return to_route('admin.catalogo.productos.edit', $producto);
    }

    public function edit(Request $request, Producto $producto): Response
    {
        Gate::authorize('catalogo.productos.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('catalogo.productos.consultar_costos');

        $producto->load([
            'variantes' => fn ($consulta) => $consulta->with(['valoresAtributo', 'articulo' => fn ($articulo) => $articulo->withExists('movimientos')])->orderByDesc('es_predeterminada')->orderBy('orden')->orderBy('id'),
            'multimedia' => fn ($consulta) => $consulta->orderBy('orden')->orderBy('id'),
            'opcionesPersonalizacion' => fn ($consulta) => $consulta->with(['valores' => fn ($valores) => $valores->orderBy('orden')])->orderBy('orden')->orderBy('id'),
            'atributos' => fn ($consulta) => $consulta->with(['valores' => fn ($valores) => $valores->orderBy('orden')->orderBy('id')])->orderBy('atributo_producto.orden'),
            'colecciones:id',
        ]);

        $historial = HistorialPrecioVariante::query()
            ->with(['variante' => fn ($consulta) => $consulta->withTrashed()->select(['id', 'sku'])])
            ->whereIn('variante_producto_id', $producto->variantes()->withTrashed()->select('id'))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $usuarios = User::query()->whereIn('id', $historial->pluck('usuario_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('admin/catalogo/productos/Editar', [
            'producto' => [
                'id' => $producto->id,
                'nombre' => $producto->nombre,
                'slug' => $producto->slug,
                'tipo' => $producto->tipo->value,
                'estado' => $producto->estado->value,
                'estado_etiqueta' => $producto->estado->etiqueta(),
                'categoria_producto_id' => $producto->categoria_producto_id,
                'impuesto_id' => $producto->impuesto_id,
                'precio_incluye_impuestos' => $producto->precio_incluye_impuestos,
                'descripcion_corta' => $producto->descripcion_corta,
                'descripcion' => $producto->descripcion,
                'instrucciones_cuidado' => $producto->instrucciones_cuidado,
                'condiciones_envio' => $producto->condiciones_envio,
                'dias_fabricacion' => $producto->dias_fabricacion,
                'requiere_aprobacion_diseno' => $producto->requiere_aprobacion_diseno,
                'destacado' => $producto->destacado,
                'orden' => $producto->orden,
                'seo_titulo' => $producto->seo_titulo,
                'seo_descripcion' => $producto->seo_descripcion,
                'publicado_en' => Formato::fechaHora($producto->publicado_en),
                'colecciones' => $producto->colecciones->modelKeys(),
                'atributos' => $producto->atributos->modelKeys(),
            ],
            'variantes' => $producto->variantes->map(fn (VarianteProducto $variante): array => [
                'id' => $variante->id,
                'sku' => $variante->sku,
                'codigo_barras' => $variante->codigo_barras,
                'nombre' => $variante->nombre,
                'precio' => Importe::aPesos($variante->precio_centavos),
                'precio_centavos' => $variante->precio_centavos,
                'precio_comparacion' => Importe::aPesos($variante->precio_comparacion_centavos),
                ...($verCostos ? ['costo_estimado' => Importe::aPesos($variante->costo_estimado_centavos)] : []),
                'peso_gramos' => $variante->peso_gramos,
                'largo_mm' => $variante->largo_mm,
                'ancho_mm' => $variante->ancho_mm,
                'alto_mm' => $variante->alto_mm,
                'es_predeterminada' => $variante->es_predeterminada,
                'activo' => $variante->activo,
                'orden' => $variante->orden,
                'controla_inventario' => $variante->articulo_inventario_id !== null,
                'tiene_movimientos' => (bool) $variante->articulo?->getAttribute('movimientos_exists'),
                'valores' => $variante->valoresAtributo->map(fn (ValorAtributo $valor): array => [
                    'id' => $valor->id,
                    'atributo_id' => $valor->atributo_id,
                    'valor' => $valor->valor,
                    'color_hex' => $valor->color_hex,
                ])->values(),
            ])->values(),
            'historialPrecios' => $historial->map(fn (HistorialPrecioVariante $registro): array => [
                'id' => $registro->id,
                'fecha' => Formato::fechaHora($registro->created_at),
                'sku' => $registro->variante?->sku,
                'precio_anterior_centavos' => $registro->precio_anterior_centavos,
                'precio_nuevo_centavos' => $registro->precio_nuevo_centavos,
                ...($verCostos ? [
                    'costo_anterior_centavos' => $registro->costo_estimado_anterior_centavos,
                    'costo_nuevo_centavos' => $registro->costo_estimado_nuevo_centavos,
                ] : []),
                'usuario' => $registro->usuario_id !== null ? $usuarios->get($registro->usuario_id) : null,
            ])->values(),
            'multimedia' => $producto->multimedia->map(fn (MultimediaProducto $elemento): array => [
                'id' => $elemento->id,
                'tipo' => $elemento->tipo->value,
                'url' => $elemento->ruta !== null ? Storage::disk('public')->url($elemento->ruta) : $elemento->url_externa,
                'es_externo' => $elemento->ruta === null,
                'texto_alternativo' => $elemento->texto_alternativo,
                'orden' => $elemento->orden,
                'es_principal' => $elemento->es_principal,
            ])->values(),
            'opcionesPersonalizacion' => $producto->opcionesPersonalizacion->map(fn (OpcionPersonalizacion $opcion): array => [
                'id' => $opcion->id,
                'etiqueta' => $opcion->etiqueta,
                'tipo' => $opcion->tipo->value,
                'tipo_etiqueta' => $opcion->tipo->etiqueta(),
                'es_obligatoria' => $opcion->es_obligatoria,
                'max_caracteres' => $opcion->max_caracteres,
                'costo_adicional' => Importe::aPesos($opcion->costo_adicional_centavos),
                'dias_adicionales' => $opcion->dias_adicionales,
                'instrucciones' => $opcion->instrucciones,
                'orden' => $opcion->orden,
                'activo' => $opcion->activo,
                'valores' => $opcion->valores->map(fn (ValorOpcionPersonalizacion $valor): array => [
                    'id' => $valor->id,
                    'valor' => $valor->valor,
                    'color_hex' => $valor->color_hex,
                    'costo_adicional' => Importe::aPesos($valor->costo_adicional_centavos),
                ])->values(),
            ])->values(),
            'atributosProducto' => $producto->atributos->map(fn (Atributo $atributo): array => [
                'id' => $atributo->id,
                'nombre' => $atributo->nombre,
                'tipo' => $atributo->tipo->value,
                'valores' => $atributo->valores->map(fn (ValorAtributo $valor): array => [
                    'id' => $valor->id,
                    'valor' => $valor->valor,
                    'color_hex' => $valor->color_hex,
                ])->values(),
            ])->values(),
            'paquete' => $producto->tipo->esPaquete() ? $this->paquetes->disponibilidad($producto) : null,
            'catalogos' => [
                'tipos' => TipoProducto::opciones(),
                'categorias' => $this->arbol->opciones(),
                'impuestos' => Impuesto::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
                'atributos' => Atributo::query()->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre']),
                'colecciones' => Coleccion::query()->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre']),
                'tiposPersonalizacion' => TipoOpcionPersonalizacion::opciones(),
            ],
            'permisos' => [
                'editar' => $usuario->can('catalogo.productos.editar'),
                'publicar' => $usuario->can('catalogo.productos.publicar'),
                'precios' => $usuario->can('catalogo.productos.editar_precios'),
                'costos' => $verCostos,
                'duplicar' => $usuario->can('catalogo.productos.crear'),
            ],
        ]);
    }

    public function update(ActualizarProductoRequest $request, Producto $producto): RedirectResponse
    {
        $this->productos->actualizar($producto, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto actualizado.']);

        return to_route('admin.catalogo.productos.edit', $producto);
    }

    public function publicar(Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.publicar');

        $this->productos->publicar($producto);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto publicado.']);

        return back();
    }

    public function despublicar(Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.publicar');

        $this->productos->despublicar($producto);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El producto volvió a borrador.']);

        return back();
    }

    public function archivar(Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.publicar');

        $this->productos->archivar($producto);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto archivado.']);

        return back();
    }

    public function duplicar(Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.crear');

        $copia = $this->productos->duplicar($producto);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$copia->nombre}» como borrador."]);

        return to_route('admin.catalogo.productos.edit', $copia);
    }

    /**
     * Atributos que definen las variantes del producto, en orden.
     */
    public function atributos(Request $request, Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');

        $datos = $request->validate([
            'atributos' => ['present', 'array', 'max:10'],
            'atributos.*' => ['integer', 'distinct', Rule::exists('atributos', 'id')],
        ]);

        $this->variantes->sincronizarAtributos($producto, array_values(array_map('intval', $datos['atributos'])));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Atributos del producto actualizados.']);

        return back();
    }

    /**
     * Colecciones del producto. Las nuevas se agregan al final de cada colección; las existentes conservan su orden.
     */
    public function colecciones(Request $request, Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');

        $datos = $request->validate([
            'colecciones' => ['present', 'array'],
            'colecciones.*' => ['integer', 'distinct', Rule::exists('colecciones', 'id')->whereNull('deleted_at')],
        ]);

        $ids = array_values(array_map('intval', $datos['colecciones']));

        DB::transaction(function () use ($producto, $ids): void {
            $actuales = DB::table('producto_coleccion')->where('producto_id', $producto->id)->pluck('orden', 'coleccion_id');
            $sincronizar = [];

            foreach ($ids as $coleccionId) {
                $sincronizar[$coleccionId] = ['orden' => $actuales->has($coleccionId)
                    ? (int) $actuales->get($coleccionId)
                    : (int) DB::table('producto_coleccion')->where('coleccion_id', $coleccionId)->max('orden') + 1];
            }

            $producto->colecciones()->sync($sincronizar);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Colecciones del producto actualizadas.']);

        return back();
    }
}
