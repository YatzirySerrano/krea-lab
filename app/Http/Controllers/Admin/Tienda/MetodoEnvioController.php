<?php

namespace App\Http\Controllers\Admin\Tienda;

use App\Actions\Tienda\GestionarMetodosEnvio;
use App\Enums\TipoMetodoEnvio;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Tienda\GuardarMetodoEnvioRequest;
use App\Models\Impuesto;
use App\Models\MetodoEnvio;
use App\Models\TarifaEnvio;
use App\Models\ZonaEnvio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Métodos de envío, zonas por código postal y tarifas por peso o importe. Sin tarifas precargadas: todo lo captura
 * el negocio. No se eliminan métodos (los envíos los referencian): se desactivan.
 */
class MetodoEnvioController extends Controller
{
    public function __construct(private readonly GestionarMetodosEnvio $gestion) {}

    public function index(Request $request): Response
    {
        Gate::authorize('tienda.envios.consultar');

        $metodos = MetodoEnvio::query()->withCount(['zonas'])->orderBy('orden')->orderBy('nombre')->get();

        return Inertia::render('admin/tienda/metodos-envio/Index', [
            'metodos' => $metodos->map(fn (MetodoEnvio $metodo): array => [
                'id' => $metodo->id,
                'nombre' => $metodo->nombre,
                'clave' => $metodo->clave,
                'tipo' => $metodo->tipo->etiqueta(),
                'activo' => $metodo->activo,
                'zonas' => $metodo->zonas_count,
                'envio_gratis_desde_centavos' => $metodo->envio_gratis_desde_centavos,
            ])->all(),
            'puedeGestionar' => $request->user()?->can('tienda.metodos_envio.gestionar') ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('tienda.metodos_envio.gestionar');

        return Inertia::render('admin/tienda/metodos-envio/Formulario', ['metodo' => null, ...$this->opciones()]);
    }

    public function store(GuardarMetodoEnvioRequest $request): RedirectResponse
    {
        $metodo = $this->gestion->guardar($request->datos());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Método «{$metodo->nombre}» guardado."]);

        return to_route('admin.tienda.metodos-envio.edit', $metodo);
    }

    public function edit(MetodoEnvio $metodo): Response
    {
        Gate::authorize('tienda.metodos_envio.gestionar');
        $metodo->load(['zonas' => fn ($q) => $q->orderBy('prioridad')->orderBy('id'), 'zonas.tarifas' => fn ($q) => $q->orderBy('id')]);

        return Inertia::render('admin/tienda/metodos-envio/Formulario', [
            'metodo' => [
                'id' => $metodo->id,
                ...$metodo->only(['nombre', 'clave', 'descripcion', 'instrucciones', 'envio_gratis_desde_centavos', 'impuesto_id', 'activo', 'orden']),
                'tipo' => $metodo->tipo->value,
                'zonas' => $metodo->zonas->map(fn (ZonaEnvio $zona): array => [
                    'id' => $zona->id,
                    'nombre' => $zona->nombre,
                    'cobertura_nacional' => $zona->cobertura_nacional,
                    'rangos_codigo_postal' => $zona->rangos_codigo_postal ?? [],
                    'prioridad' => $zona->prioridad,
                    'activo' => $zona->activo,
                    'tarifas' => $zona->tarifas->map(fn (TarifaEnvio $tarifa): array => [
                        'id' => $tarifa->id,
                        ...$tarifa->only(['peso_minimo_gramos', 'peso_maximo_gramos', 'importe_minimo_centavos', 'importe_maximo_centavos', 'costo_centavos', 'dias_entrega_minimo', 'dias_entrega_maximo', 'activo']),
                    ])->all(),
                ])->all(),
            ],
            ...$this->opciones(),
        ]);
    }

    public function update(GuardarMetodoEnvioRequest $request, MetodoEnvio $metodo): RedirectResponse
    {
        $this->gestion->guardar($request->datos(), $metodo);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Método de envío actualizado.']);

        return to_route('admin.tienda.metodos-envio.edit', $metodo);
    }

    /**
     * @return array<string, mixed>
     */
    private function opciones(): array
    {
        return [
            'tipos' => TipoMetodoEnvio::opciones(),
            'impuestos' => Impuesto::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Impuesto $impuesto): array => ['valor' => (string) $impuesto->id, 'etiqueta' => $impuesto->nombre])->all(),
        ];
    }
}
