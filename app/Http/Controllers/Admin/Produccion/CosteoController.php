<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Enums\ClaveTarifaCosteo;
use App\Enums\EstadoVersionReceta;
use App\Http\Controllers\Controller;
use App\Models\Receta;
use App\Models\VarianteProducto;
use App\Models\VersionReceta;
use App\Services\Costeo\CalculadoraCostoEstandar;
use App\Services\Costeo\CalculadoraPrecio;
use App\Services\Costeo\ResultadoCostoEstandar;
use App\Services\Costeo\TarifasVigentes;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Costeo estándar por producto/variante: costo estimado, precio actual, margen y markup, y precio sugerido.
 * Solo con `produccion.costos.consultar`. El precio sugerido es una referencia: nunca modifica el precio comercial.
 */
class CosteoController extends Controller
{
    public function __construct(
        private readonly CalculadoraCostoEstandar $calculadora,
        private readonly CalculadoraPrecio $precios,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('produccion.costos.consultar');

        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:100']]);

        $recetas = Receta::query()
            ->where('activo', true)
            ->whereHas('versionActiva')
            ->with(['producto.impuesto', 'producto.variantes', 'variante', 'versionActiva'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhereHas('producto', fn (Builder $p) => $p->withTrashed()->where('nombre', 'like', "%{$buscar}%"))))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString()
            ->through(function (Receta $receta): array {
                /** @var VersionReceta $version */
                $version = $receta->versionActiva;
                $resultado = $this->calculadora->calcular($version);

                return [
                    'id' => $receta->id,
                    'nombre' => $receta->nombre,
                    'producto' => $receta->producto->nombre,
                    'version' => $version->numero,
                    'completo' => $resultado->completo,
                    'faltantes' => count($resultado->faltantes),
                    'costo_unitario_centavos' => $resultado->totalCentavos(),
                    'variantes' => $this->variantesConMargen($receta, $resultado),
                ];
            });

        return Inertia::render('admin/produccion/costeo/Index', [
            'recetas' => $recetas,
            'filtros' => ['buscar' => $filtros['buscar'] ?? ''],
        ]);
    }

    public function show(Request $request, Receta $receta): Response
    {
        Gate::authorize('produccion.costos.consultar');

        $datos = $request->validate([
            'version' => ['nullable', 'integer', Rule::exists('versiones_receta', 'id')->where('receta_id', $receta->id)],
            'cantidad' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:1000000'],
            'margen_objetivo' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'lt:100'],
            'markup_objetivo' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:10000'],
        ]);

        $receta->load(['producto.impuesto', 'producto.variantes', 'variante']);
        $versiones = $receta->versiones()->orderByDesc('numero')->get();
        $version = isset($datos['version'])
            ? $versiones->firstWhere('id', (int) $datos['version'])
            : ($versiones->firstWhere('estado', EstadoVersionReceta::Activa) ?? $versiones->first());

        $cantidad = isset($datos['cantidad']) ? Decimal::normalizar((string) $datos['cantidad']) : '1.0000';
        $resultado = $version instanceof VersionReceta ? $this->calculadora->calcular($version, $cantidad) : null;
        $tarifas = TarifasVigentes::en(now());
        $multiplo = $tarifas->valor(ClaveTarifaCosteo::MultiploRedondeoPrecio);
        $multiploCentavos = $multiplo !== null ? max(1, Decimal::redondearEntero($multiplo)) : 1;
        $costoUnitario = $resultado?->costoUnitarioCentavos !== null ? Decimal::redondearEntero($resultado->costoUnitarioCentavos) : null;

        $sugerido = null;

        if ($costoUnitario !== null) {
            try {
                $sugerido = [
                    'desde_margen' => isset($datos['margen_objetivo']) ? $this->precios->precioDesdeMargen($costoUnitario, (string) $datos['margen_objetivo'], $multiploCentavos) : null,
                    'desde_markup' => isset($datos['markup_objetivo']) ? $this->precios->precioDesdeMarkup($costoUnitario, (string) $datos['markup_objetivo'], $multiploCentavos) : null,
                    'multiplo_centavos' => $multiploCentavos,
                ];
            } catch (InvalidArgumentException) {
                $sugerido = null;
            }
        }

        return Inertia::render('admin/produccion/costeo/Detalle', [
            'receta' => [
                'id' => $receta->id,
                'nombre' => $receta->nombre,
                'producto' => $receta->producto->nombre,
                'variante' => $receta->variante !== null ? ($receta->variante->nombre ?? $receta->variante->sku) : null,
            ],
            'versiones' => $versiones->map(fn (VersionReceta $v): array => [
                'valor' => (string) $v->id,
                'etiqueta' => "Versión {$v->numero} ({$v->estado->etiqueta()})",
            ])->values(),
            'versionSeleccionada' => $version !== null ? ['id' => $version->id, 'numero' => $version->numero, 'estado' => $version->estado->value] : null,
            'parametros' => [
                'cantidad' => $cantidad,
                'margen_objetivo' => isset($datos['margen_objetivo']) ? (string) $datos['margen_objetivo'] : '',
                'markup_objetivo' => isset($datos['markup_objetivo']) ? (string) $datos['markup_objetivo'] : '',
            ],
            'resultado' => $resultado?->toArray(),
            'calculadoEn' => Formato::fechaHora(now()),
            'variantes' => $resultado !== null ? $this->variantesConMargen($receta, $resultado) : [],
            'sugerido' => $sugerido,
            'puedeEditarTarifas' => $request->user()?->can('produccion.tarifas.editar') ?? false,
            'puedeEditarPrecios' => ($request->user()?->can('catalogo.productos.editar_precios') ?? false) && Route::has('admin.catalogo.productos.edit'),
        ]);
    }

    /**
     * Precio actual, precio neto, comisión estimada, margen y markup por variante a la que aplica la receta.
     *
     * @return list<array<string, mixed>>
     */
    private function variantesConMargen(Receta $receta, ResultadoCostoEstandar $resultado): array
    {
        $tarifas = TarifasVigentes::en(now());
        $costo = $resultado->costoUnitarioCentavos !== null ? Decimal::redondearEntero($resultado->costoUnitarioCentavos) : null;
        $variantes = $receta->variante !== null ? collect([$receta->variante]) : $receta->producto->variantes;
        $tasa = $receta->producto->impuesto?->tasa;

        return array_values($variantes->map(function (VarianteProducto $variante) use ($receta, $costo, $tarifas, $tasa): array {
            $neto = $this->precios->precioNeto($variante->precio_centavos, $receta->producto->precio_incluye_impuestos, $tasa);
            $comision = $this->precios->comisionEstimada(
                $variante->precio_centavos,
                $tarifas->valor(ClaveTarifaCosteo::ComisionPasarelaPorcentaje),
                $tarifas->valor(ClaveTarifaCosteo::ComisionPasarelaFija),
            );

            return [
                'id' => $variante->id,
                'nombre' => $variante->nombre ?? 'Predeterminada',
                'sku' => $variante->sku,
                'precio_centavos' => $variante->precio_centavos,
                'precio_neto_centavos' => $neto,
                'comision_estimada_centavos' => $comision,
                'margen' => $costo !== null ? $this->precios->margen($neto, $costo) : null,
                'markup' => $costo !== null ? $this->precios->markup($neto, $costo) : null,
                'margen_despues_comision' => $costo !== null ? $this->precios->margen($neto, $costo + $comision) : null,
            ];
        })->all());
    }
}
