<?php

namespace App\Http\Controllers\Admin\Posventa;

use App\Actions\Posventa\GestionarDevoluciones;
use App\Actions\Posventa\GestionarEvidenciasPosventa;
use App\Enums\CondicionDevolucion;
use App\Enums\EstadoDevolucion;
use App\Enums\MotivoDevolucion;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionDevolucion;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Posventa\RecibirDevolucionRequest;
use App\Http\Requests\Posventa\SolicitarDevolucionRequest;
use App\Models\Devolucion;
use App\Models\LineaVenta;
use App\Models\Pago;
use App\Models\PoliticaPosventa;
use App\Models\User;
use App\Models\Venta;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bandeja de devoluciones del ERP: captura, autorización, recepción con inspección y resolución.
 */
class DevolucionController extends Controller
{
    use PresentaPosventa;

    public function __construct(private readonly GestionarDevoluciones $devoluciones) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Devolucion::class);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoDevolucion::class)],
            'origen' => ['nullable', Rule::enum(OrigenPosventa::class)],
        ]);

        $devoluciones = Devolucion::query()
            ->with(['cliente:id,nombre', 'venta:id,folio'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhereHas('venta', fn (Builder $q) => $q->where('folio', 'like', '%'.mb_strtoupper($buscar).'%'))
                ->orWhereHas('cliente', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['origen'] ?? null, fn (Builder $q, string $origen) => $q->where('origen', $origen))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Devolucion $d): array => $this->devolucionFila($d));

        return Inertia::render('admin/posventa/devoluciones/Index', [
            'devoluciones' => $devoluciones,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? '', 'origen' => $filtros['origen'] ?? ''],
            'estados' => EstadoDevolucion::opciones(),
            'origenes' => OrigenPosventa::opciones(),
            'puedeCrear' => $request->user()?->can('create', Devolucion::class) ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Devolucion::class);
        $folio = trim((string) ($request->validate(['venta' => ['nullable', 'string', 'max:30']])['venta'] ?? ''));
        $venta = $folio !== '' ? Venta::query()->with(['cliente:id,nombre', 'lineas'])->where('folio', mb_strtoupper($folio))->first() : null;
        $politica = PoliticaPosventa::vigente();

        return Inertia::render('admin/posventa/devoluciones/Crear', [
            'busqueda' => $folio,
            'venta' => $venta === null ? null : $this->ventaDevolvible($venta, $politica),
            'motivos' => MotivoDevolucion::opciones(),
            'resoluciones' => ResolucionDevolucion::opciones(),
            'politica' => [
                'dias_ventana' => $politica->dias_ventana_devolucion,
                'regla_personalizados' => $politica->regla_personalizados?->etiqueta(),
            ],
        ]);
    }

    public function store(SolicitarDevolucionRequest $request, GestionarEvidenciasPosventa $evidencias): RedirectResponse
    {
        Gate::authorize('create', Devolucion::class);
        /** @var User $usuario */
        $usuario = $request->user();
        $venta = Venta::query()->findOrFail($request->integer('venta_id'));

        $devolucion = $this->devoluciones->solicitar(
            $venta, OrigenPosventa::Erp, $request->motivo(), $request->string('descripcion')->toString(), $request->lineas(),
            $usuario, $request->string('clave_idempotencia')->toString(), $request->resolucionSolicitada(),
        );

        if ($devolucion->wasRecentlyCreated) {
            $evidencias->adjuntar($devolucion, $request->fotos(), $usuario);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Devolución {$devolucion->folio} registrada."]);

        return to_route('admin.posventa.devoluciones.show', $devolucion);
    }

    public function show(Request $request, Devolucion $devolucion): Response
    {
        Gate::authorize('view', $devolucion);
        /** @var User $usuario */
        $usuario = $request->user();
        $puedeResolver = $usuario->can('resolver', $devolucion);

        return Inertia::render('admin/posventa/devoluciones/Detalle', [
            'devolucion' => $this->devolucionDetalle($devolucion),
            'eventos' => $this->lineaTiempo($devolucion),
            'evidencias' => $this->evidenciasDe($devolucion, fn ($e): string => route('admin.posventa.evidencias.descargar', $e)),
            'cobros' => $puedeResolver ? $this->devoluciones->cobrosReembolsables($devolucion->venta)->map(fn (Pago $p): array => [
                'valor' => (string) $p->id,
                'etiqueta' => "{$p->folio} · {$p->metodo->etiqueta()} · ".Formato::fechaHora($p->fecha_pago),
                'monto_centavos' => $p->monto_centavos,
            ])->values() : [],
            'condiciones' => CondicionDevolucion::opciones(),
            'resoluciones' => ResolucionDevolucion::opciones(),
            'permisos' => [
                'autorizar' => $usuario->can('autorizar', $devolucion),
                'recibir' => $usuario->can('recibir', $devolucion),
                'resolver' => $puedeResolver,
                'cancelar' => $usuario->can('cancelar', $devolucion),
                'adjuntar' => $usuario->can('adjuntarEvidencia', $devolucion),
                'nota_credito' => $usuario->can('comercial.notas_credito.crear'),
                'reembolsar' => $usuario->can('finanzas.reembolsos.autorizar'),
            ],
        ]);
    }

    public function aprobar(Request $request, Devolucion $devolucion): RedirectResponse
    {
        Gate::authorize('autorizar', $devolucion);
        $datos = $request->validate(['notas' => ['nullable', 'string', 'max:1000']]);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->devoluciones->aprobar($devolucion, $usuario, $datos['notas'] ?? null);

        return $this->volver($devolucion, 'Devolución aprobada.');
    }

    public function rechazar(Request $request, Devolucion $devolucion): RedirectResponse
    {
        Gate::authorize('autorizar', $devolucion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Indica el motivo del rechazo.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->devoluciones->rechazar($devolucion, $datos['motivo'], $usuario);

        return $this->volver($devolucion, 'Devolución rechazada.');
    }

    public function recibir(RecibirDevolucionRequest $request, Devolucion $devolucion): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $this->devoluciones->recibir($devolucion, $request->inspeccion(), $usuario);

        return $this->volver($devolucion, 'Recepción registrada.');
    }

    public function resolver(Request $request, Devolucion $devolucion): RedirectResponse
    {
        Gate::authorize('resolver', $devolucion);
        $datos = $request->validate([
            'resolucion' => ['required', Rule::enum(ResolucionDevolucion::class)],
            'pago_id' => ['nullable', 'required_if:resolucion,reembolso', 'integer'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ], ['pago_id.required_if' => 'Selecciona el cobro a reembolsar.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $pago = isset($datos['pago_id']) ? Pago::query()->find((int) $datos['pago_id']) : null;

        $this->devoluciones->resolver($devolucion, ResolucionDevolucion::from($datos['resolucion']), $usuario, $pago, $datos['notas'] ?? null);

        return $this->volver($devolucion, 'Devolución resuelta.');
    }

    public function cancelar(Request $request, Devolucion $devolucion): RedirectResponse
    {
        Gate::authorize('cancelar', $devolucion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Indica el motivo de la cancelación.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->devoluciones->cancelar($devolucion, $datos['motivo'], $usuario);

        return $this->volver($devolucion, 'Devolución cancelada.');
    }

    public function evidencias(Request $request, Devolucion $devolucion, GestionarEvidenciasPosventa $evidencias): RedirectResponse
    {
        Gate::authorize('adjuntarEvidencia', $devolucion);
        $request->validate(['fotos' => ['required', 'array', 'min:1'], ...array_slice(GestionarEvidenciasPosventa::reglas(), 1)]);
        /** @var User $usuario */
        $usuario = $request->user();
        /** @var list<UploadedFile> $fotos */
        $fotos = array_values($request->file('fotos', []));
        $evidencias->adjuntar($devolucion, $fotos, $usuario);

        return $this->volver($devolucion, 'Evidencia adjuntada.');
    }

    /**
     * Venta con sus líneas devolvibles para la captura en el ERP.
     *
     * @return array<string, mixed>
     */
    private function ventaDevolvible(Venta $venta, PoliticaPosventa $politica): array
    {
        return [
            'id' => $venta->id,
            'folio' => $venta->folio,
            'fecha' => Formato::fechaHora($venta->reconocida_en),
            'cliente' => $venta->cliente?->nombre,
            'tiene_cliente' => $venta->cliente_id !== null,
            'fin_ventana' => Formato::fechaHora(GestionarDevoluciones::finVentana($venta, $politica)),
            'lineas' => $venta->lineas->map(fn (LineaVenta $l): array => [
                'id' => $l->id,
                'descripcion' => $l->descripcion,
                'sku' => $l->sku,
                'concepto' => $l->concepto->value,
                'cantidad' => Decimal::normalizar($l->cantidad),
                'disponible' => $this->devoluciones->cantidadDisponible($l),
                'es_personalizado' => GestionarDevoluciones::esPersonalizado($l),
                'total_centavos' => $l->total_centavos,
            ])->values(),
        ];
    }

    private function volver(Devolucion $devolucion, string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('admin.posventa.devoluciones.show', $devolucion);
    }
}
