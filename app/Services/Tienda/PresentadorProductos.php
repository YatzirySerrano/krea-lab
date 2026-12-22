<?php

namespace App\Services\Tienda;

use App\Enums\EstadoProducto;
use App\Enums\TipoMultimedia;
use App\Enums\TipoProducto;
use App\Models\MultimediaProducto;
use App\Models\Producto;
use App\Models\VarianteProducto;
use App\Services\Contenido\SerializadorMedios;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Presentación pública de productos: solo datos de venta. Nunca costos, márgenes ni existencias por almacén.
 *
 * Reglas:
 * - Solo productos `publicado`; variantes activas.
 * - Precio: el menor `precio_centavos > 0` de las variantes activas. Si ninguna variante activa tiene precio,
 *   el producto es «sujeto a cotización» (precio null, nunca $0). El catálogo exige precio para publicar, así que
 *   esto ocurre cuando una variante con precio se desactiva después; cuando el catálogo agregue un indicador
 *   explícito (`sujeto_a_cotizacion`) se usará en su lugar.
 * - Precio anterior (promoción): `precio_comparacion_centavos` cuando es mayor que el precio vigente.
 * - Disponibilidad: variante con inventario controlado → existencias disponibles (cantidad − reservada, todos los
 *   almacenes activos) > 0 = `en_existencia`; sin existencias = `agotado`, salvo productos fabricados bajo pedido o
 *   personalizables (`bajo_pedido`). Variante sin inventario controlado = `bajo_pedido`.
 *
 * @phpstan-import-type Medio from SerializadorMedios
 *
 * @phpstan-type ProductoResumen array{id: int, slug: string, nombre: string, url: string, medio: Medio|null, precioCentavos: int|null, precioAnteriorCentavos: int|null, sujetoACotizacion: bool, personalizable: bool}
 * @phpstan-type ProductoTarjeta array{id: int, slug: string, nombre: string, url: string, medio: Medio|null, precioCentavos: int|null, precioAnteriorCentavos: int|null, sujetoACotizacion: bool, personalizable: bool, precioDesde: bool, disponibilidad: string, categoria: string|null}
 */
class PresentadorProductos
{
    public const string EN_EXISTENCIA = 'en_existencia';

    public const string BAJO_PEDIDO = 'bajo_pedido';

    public const string AGOTADO = 'agotado';

    /** @var array<int, numeric-string> */
    private array $existencias = [];

    public function __construct(private readonly SerializadorMedios $medios) {}

    /**
     * Consulta base de productos visibles en la tienda con lo necesario para presentarlos.
     *
     * @return Builder<Producto>
     */
    public function consultaPublica(): Builder
    {
        return Producto::query()
            ->where('estado', EstadoProducto::Publicado)
            ->with([
                'categoria:id,nombre,slug',
                'variantes' => fn (HasMany $consulta) => $consulta->where('activo', true)->orderByDesc('es_predeterminada')->orderBy('orden')->orderBy('id'),
                'multimedia' => fn (HasMany $consulta) => $consulta->where('tipo', TipoMultimedia::Imagen)->orderByDesc('es_principal')->orderBy('orden'),
            ])
            ->withExists(['opcionesPersonalizacion as tiene_personalizacion' => fn (Builder $consulta) => $consulta->where('activo', true)]);
    }

    /**
     * Precarga las existencias disponibles de las variantes de los productos (una consulta).
     *
     * @param  iterable<Producto>  $productos
     */
    public function precargarExistencias(iterable $productos): void
    {
        $articulos = [];

        foreach ($productos as $producto) {
            foreach ($producto->variantes as $variante) {
                if ($variante->articulo_inventario_id !== null && ! array_key_exists($variante->articulo_inventario_id, $this->existencias)) {
                    $articulos[] = $variante->articulo_inventario_id;
                }
            }
        }

        if ($articulos === []) {
            return;
        }

        $sumas = DB::table('existencias')
            ->join('almacenes', 'almacenes.id', '=', 'existencias.almacen_id')
            ->join('articulos_inventario', 'articulos_inventario.id', '=', 'existencias.articulo_inventario_id')
            ->where('almacenes.activo', true)
            ->where('articulos_inventario.activo', true)
            ->whereIn('existencias.articulo_inventario_id', array_unique($articulos))
            ->groupBy('existencias.articulo_inventario_id')
            ->selectRaw('existencias.articulo_inventario_id as articulo, SUM(existencias.cantidad - existencias.cantidad_reservada) as disponible')
            ->pluck('disponible', 'articulo');

        foreach (array_unique($articulos) as $articulo) {
            $valor = is_scalar($sumas->get($articulo)) ? (string) $sumas->get($articulo) : '0';
            $this->existencias[$articulo] = is_numeric($valor) ? $valor : '0';
        }
    }

    /**
     * @return ProductoResumen
     */
    public function resumen(Producto $producto): array
    {
        [$precio, $anterior] = $this->precio($producto);

        return [
            'id' => $producto->id,
            'slug' => $producto->slug,
            'nombre' => $producto->nombre,
            'url' => route('tienda.productos.show', $producto->slug),
            'medio' => $this->imagenPrincipal($producto),
            'precioCentavos' => $precio,
            'precioAnteriorCentavos' => $anterior,
            'sujetoACotizacion' => $precio === null,
            'personalizable' => $this->esPersonalizable($producto),
        ];
    }

    /**
     * @return ProductoTarjeta
     */
    public function tarjeta(Producto $producto): array
    {
        $precios = $producto->variantes->map(fn (VarianteProducto $variante): int => $variante->precio_centavos)->filter(fn (int $precio): bool => $precio > 0)->unique();

        return [
            ...$this->resumen($producto),
            'precioDesde' => $precios->count() > 1,
            'disponibilidad' => $this->disponibilidadProducto($producto),
            'categoria' => $producto->categoria?->nombre,
        ];
    }

    /**
     * @param  Collection<int, Producto>  $productos
     * @return list<ProductoTarjeta>
     */
    public function tarjetas(Collection $productos): array
    {
        $this->precargarExistencias($productos);

        $tarjetas = [];

        foreach ($productos as $producto) {
            $tarjetas[] = $this->tarjeta($producto);
        }

        return $tarjetas;
    }

    /**
     * Precio vigente y anterior (promoción) en centavos de las variantes activas cargadas.
     *
     * @return array{0: int|null, 1: int|null}
     */
    public function precio(Producto $producto): array
    {
        $conPrecio = $producto->variantes->filter(fn (VarianteProducto $variante): bool => $variante->precio_centavos > 0);

        if ($conPrecio->isEmpty()) {
            return [null, null];
        }

        /** @var VarianteProducto $menor */
        $menor = $conPrecio->sortBy('precio_centavos')->first();

        return [$menor->precio_centavos, $this->precioAnterior($menor)];
    }

    public function precioAnterior(VarianteProducto $variante): ?int
    {
        $comparacion = $variante->precio_comparacion_centavos;

        return $comparacion !== null && $variante->precio_centavos > 0 && $comparacion > $variante->precio_centavos ? $comparacion : null;
    }

    public function disponibilidadVariante(Producto $producto, VarianteProducto $variante): string
    {
        if ($variante->articulo_inventario_id === null) {
            return self::BAJO_PEDIDO;
        }

        $disponible = $this->existencias[$variante->articulo_inventario_id] ?? '0';

        if (bccomp($disponible, '0', 4) > 0) {
            return self::EN_EXISTENCIA;
        }

        return in_array($producto->tipo, [TipoProducto::BajoPedido, TipoProducto::Personalizable, TipoProducto::Servicio], true)
            ? self::BAJO_PEDIDO
            : self::AGOTADO;
    }

    public function disponibilidadProducto(Producto $producto): string
    {
        $estados = $producto->variantes->map(fn (VarianteProducto $variante): string => $this->disponibilidadVariante($producto, $variante));

        return match (true) {
            $estados->contains(self::EN_EXISTENCIA) => self::EN_EXISTENCIA,
            $estados->contains(self::BAJO_PEDIDO) => self::BAJO_PEDIDO,
            default => self::AGOTADO,
        };
    }

    public function esPersonalizable(Producto $producto): bool
    {
        return $producto->tipo === TipoProducto::Personalizable || (bool) $producto->getAttribute('tiene_personalizacion');
    }

    /**
     * @return Medio|null
     */
    public function imagenPrincipal(Producto $producto): ?array
    {
        /** @var MultimediaProducto|null $imagen */
        $imagen = $producto->multimedia->first(fn (MultimediaProducto $multimedia): bool => $multimedia->tipo === TipoMultimedia::Imagen && $multimedia->ruta !== null);

        return $imagen === null ? null : $this->medios->desdeMultimediaProducto($imagen, $producto->nombre);
    }
}
