<?php

namespace App\Http\Controllers\Cuenta;

use App\Actions\Posventa\GestionarDevoluciones;
use App\Actions\Posventa\GestionarEvidenciasPosventa;
use App\Enums\ConceptoLinea;
use App\Enums\MotivoDevolucion;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionDevolucion;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Cuenta\Concerns\ClienteDelPortal;
use App\Http\Requests\Posventa\SolicitarDevolucionRequest;
use App\Models\Devolucion;
use App\Models\EvidenciaPosventa;
use App\Models\LineaVenta;
use App\Models\PoliticaPosventa;
use App\Models\User;
use App\Models\Venta;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal: devoluciones del cliente. Solo sobre sus ventas (entregadas = reconocidas) dentro de la ventana
 * configurada; toda consulta se filtra por el cliente del usuario.
 */
class DevolucionController extends Controller
{
    use ClienteDelPortal, PresentaPosventa;

    public function __construct(private readonly GestionarDevoluciones $devoluciones) {}

    public function index(Request $request): Response
    {
        $cliente = $this->clienteDe($request);

        return Inertia::render('cuenta/devoluciones/Index', [
            'devoluciones' => $cliente === null ? [] : Devolucion::query()
                ->with(['cliente:id,nombre', 'venta:id,folio'])
                ->where('cliente_id', $cliente->id)
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (Devolucion $d): array => $this->devolucionFila($d))
                ->values(),
            'politica' => $this->politica(),
        ]);
    }

    public function create(Request $request): Response
    {
        $cliente = $this->clienteDe($request);
        $politica = PoliticaPosventa::vigente();
        $ventas = [];

        if ($cliente !== null && $politica->dias_ventana_devolucion !== null) {
            $desde = CarbonImmutable::now()->subDays($politica->dias_ventana_devolucion);
            $ventas = Venta::query()
                ->with('lineas')
                ->where('cliente_id', $cliente->id)
                ->where('reconocida_en', '>=', $desde)
                ->orderByDesc('reconocida_en')
                ->limit(50)
                ->get()
                ->map(fn (Venta $v): array => [
                    'id' => $v->id,
                    'folio' => $v->folio,
                    'fecha' => Formato::fechaHora($v->reconocida_en),
                    'fin_ventana' => Formato::fechaHora(GestionarDevoluciones::finVentana($v, $politica)),
                    'lineas' => $v->lineas->where('concepto', ConceptoLinea::Producto)->map(fn (LineaVenta $l): array => [
                        'id' => $l->id,
                        'descripcion' => $l->descripcion,
                        'cantidad' => Decimal::normalizar($l->cantidad),
                        'disponible' => $this->devoluciones->cantidadDisponible($l),
                        'es_personalizado' => GestionarDevoluciones::esPersonalizado($l),
                    ])->values()->all(),
                ])
                ->filter(fn (array $v): bool => collect($v['lineas'])->contains(fn (array $l): bool => Decimal::esPositivo($l['disponible'])))
                ->values()
                ->all();
        }

        return Inertia::render('cuenta/devoluciones/Crear', [
            'ventas' => $ventas,
            'motivos' => MotivoDevolucion::opciones(),
            'resoluciones' => ResolucionDevolucion::opciones(),
            'politica' => $this->politica(),
        ]);
    }

    public function store(SolicitarDevolucionRequest $request, GestionarEvidenciasPosventa $evidencias): RedirectResponse
    {
        $cliente = $this->clienteRequerido($request);
        /** @var User $usuario */
        $usuario = $request->user();
        $venta = Venta::query()->where('cliente_id', $cliente->id)->findOrFail($request->integer('venta_id'));

        $devolucion = $this->devoluciones->solicitar(
            $venta, OrigenPosventa::Portal, $request->motivo(), $request->string('descripcion')->toString(), $request->lineas(),
            $usuario, $request->string('clave_idempotencia')->toString(), $request->resolucionSolicitada(),
        );

        if ($devolucion->wasRecentlyCreated) {
            $evidencias->adjuntar($devolucion, $request->fotos(), $usuario);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Recibimos tu solicitud {$devolucion->folio}."]);

        return to_route('cuenta.devoluciones.show', $devolucion);
    }

    public function show(Request $request, Devolucion $devolucion): Response
    {
        Gate::authorize('verComoCliente', $devolucion);
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('cuenta/devoluciones/Detalle', [
            'devolucion' => $this->devolucionDetalle($devolucion, paraCliente: true),
            'eventos' => $this->lineaTiempo($devolucion, paraCliente: true),
            'evidencias' => $this->evidenciasDe($devolucion, fn (EvidenciaPosventa $e): string => route('cuenta.devoluciones.evidencias', [$devolucion, $e])),
            'puedeCancelar' => $usuario->can('cancelarComoCliente', $devolucion),
        ]);
    }

    public function cancelar(Request $request, Devolucion $devolucion): RedirectResponse
    {
        Gate::authorize('cancelarComoCliente', $devolucion);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->devoluciones->cancelar($devolucion, 'Cancelada por el cliente', $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud cancelada.']);

        return to_route('cuenta.devoluciones.show', $devolucion);
    }

    public function evidencia(Request $request, Devolucion $devolucion, EvidenciaPosventa $evidencia, GestionarEvidenciasPosventa $evidencias): StreamedResponse
    {
        Gate::authorize('verComoCliente', $devolucion);
        abort_unless($evidencia->evidenciable_type === $devolucion->getMorphClass() && $evidencia->evidenciable_id === $devolucion->id, 404);
        /** @var User $usuario */
        $usuario = $request->user();

        return $evidencias->descargar($evidencia, $usuario);
    }

    /**
     * @return array{dias_ventana: int|null, texto: string|null}
     */
    private function politica(): array
    {
        $politica = PoliticaPosventa::vigente();

        return ['dias_ventana' => $politica->dias_ventana_devolucion, 'texto' => $politica->politica_devoluciones];
    }
}
