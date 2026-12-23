<?php

namespace App\Http\Controllers\Admin\Posventa;

use App\Actions\Catalogo\Importe;
use App\Actions\Posventa\GestionarEvidenciasPosventa;
use App\Actions\Posventa\GestionarGarantias;
use App\Enums\EstadoReclamacionGarantia;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionGarantia;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Posventa\ReclamarGarantiaRequest;
use App\Models\Garantia;
use App\Models\ReclamacionGarantia;
use App\Models\User;
use App\Models\Venta;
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
 * Bandeja de reclamaciones de garantía del ERP. El costo de la garantía solo viaja con `comercial.costos.consultar`.
 */
class ReclamacionGarantiaController extends Controller
{
    use PresentaPosventa;

    public function __construct(private readonly GestionarGarantias $garantias) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ReclamacionGarantia::class);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoReclamacionGarantia::class)],
        ]);

        $reclamaciones = ReclamacionGarantia::query()
            ->with(['cliente:id,nombre', 'garantia:id,descripcion,venta_id'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhereHas('cliente', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))
                ->orWhereHas('garantia', fn (Builder $q) => $q->where('descripcion', 'like', "%{$buscar}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ReclamacionGarantia $r): array => $this->reclamacionFila($r));

        return Inertia::render('admin/posventa/garantias/Index', [
            'reclamaciones' => $reclamaciones,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'estados' => EstadoReclamacionGarantia::opciones(),
            'puedeCrear' => $request->user()?->can('create', ReclamacionGarantia::class) ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', ReclamacionGarantia::class);
        $folio = trim((string) ($request->validate(['venta' => ['nullable', 'string', 'max:30']])['venta'] ?? ''));
        $venta = $folio !== '' ? Venta::query()->with('cliente:id,nombre')->where('folio', mb_strtoupper($folio))->first() : null;

        return Inertia::render('admin/posventa/garantias/Crear', [
            'busqueda' => $folio,
            'venta' => $venta === null ? null : [
                'id' => $venta->id,
                'folio' => $venta->folio,
                'fecha' => Formato::fechaHora($venta->reconocida_en),
                'cliente' => $venta->cliente?->nombre,
                'garantias' => $this->garantias->asegurarDeVenta($venta)->load('venta:id,folio')->map(fn (Garantia $g): array => $this->garantiaFila($g))->values(),
            ],
        ]);
    }

    public function store(ReclamarGarantiaRequest $request, GestionarEvidenciasPosventa $evidencias): RedirectResponse
    {
        Gate::authorize('create', ReclamacionGarantia::class);
        /** @var User $usuario */
        $usuario = $request->user();
        $garantia = Garantia::query()->findOrFail($request->integer('garantia_id'));

        $reclamacion = $this->garantias->reclamar(
            $garantia, OrigenPosventa::Erp, $request->string('cantidad')->toString(), $request->string('descripcion_falla')->toString(),
            $usuario, $request->string('clave_idempotencia')->toString(),
        );

        if ($reclamacion->wasRecentlyCreated) {
            $evidencias->adjuntar($reclamacion, $request->fotos(), $usuario);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Reclamación {$reclamacion->folio} registrada."]);

        return to_route('admin.posventa.garantias.show', $reclamacion);
    }

    public function show(Request $request, ReclamacionGarantia $reclamacion): Response
    {
        Gate::authorize('view', $reclamacion);
        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('comercial.costos.consultar');

        return Inertia::render('admin/posventa/garantias/Detalle', [
            'reclamacion' => $this->reclamacionDetalle($reclamacion, verCostos: $verCostos),
            'eventos' => $this->lineaTiempo($reclamacion),
            'evidencias' => $this->evidenciasDe($reclamacion, fn ($e): string => route('admin.posventa.evidencias.descargar', $e)),
            'resoluciones' => ResolucionGarantia::opciones(),
            'verCostos' => $verCostos,
            'permisos' => [
                'diagnosticar' => $usuario->can('diagnosticar', $reclamacion),
                'rechazar' => $usuario->can('rechazar', $reclamacion),
                'resolver' => $usuario->can('resolver', $reclamacion),
                'cancelar' => $usuario->can('cancelar', $reclamacion),
                'adjuntar' => $usuario->can('adjuntarEvidencia', $reclamacion),
                'nota_credito' => $usuario->can('comercial.notas_credito.crear'),
            ],
        ]);
    }

    public function diagnosticar(Request $request, ReclamacionGarantia $reclamacion): RedirectResponse
    {
        Gate::authorize('diagnosticar', $reclamacion);
        $datos = $request->validate(['diagnostico' => ['required', 'string', 'max:1000']], ['diagnostico.required' => 'Describe el diagnóstico.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->garantias->diagnosticar($reclamacion, $datos['diagnostico'], $usuario);

        return $this->volver($reclamacion, 'Diagnóstico registrado.');
    }

    public function resolver(Request $request, ReclamacionGarantia $reclamacion): RedirectResponse
    {
        Gate::authorize('resolver', $reclamacion);
        $datos = $request->validate([
            'resolucion' => ['required', Rule::enum(ResolucionGarantia::class)],
            'detalle' => ['nullable', 'string', 'max:1000'],
            'costo' => ['nullable', 'string', 'regex:'.Importe::PATRON_PESOS],
        ], ['costo.regex' => 'Captura el costo en pesos, con hasta dos decimales.']);
        /** @var User $usuario */
        $usuario = $request->user();

        $this->garantias->resolver(
            $reclamacion, ResolucionGarantia::from($datos['resolucion']), $usuario, $datos['detalle'] ?? null,
            $usuario->can('comercial.costos.consultar') ? Importe::aCentavosOpcional($datos['costo'] ?? null) : null,
        );

        return $this->volver($reclamacion, 'Reclamación resuelta.');
    }

    public function rechazar(Request $request, ReclamacionGarantia $reclamacion): RedirectResponse
    {
        Gate::authorize('rechazar', $reclamacion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Indica el motivo del rechazo.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->garantias->rechazar($reclamacion, $datos['motivo'], $usuario);

        return $this->volver($reclamacion, 'Reclamación rechazada.');
    }

    public function cancelar(Request $request, ReclamacionGarantia $reclamacion): RedirectResponse
    {
        Gate::authorize('cancelar', $reclamacion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Indica el motivo de la cancelación.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->garantias->cancelar($reclamacion, $datos['motivo'], $usuario);

        return $this->volver($reclamacion, 'Reclamación cancelada.');
    }

    public function evidencias(Request $request, ReclamacionGarantia $reclamacion, GestionarEvidenciasPosventa $evidencias): RedirectResponse
    {
        Gate::authorize('adjuntarEvidencia', $reclamacion);
        $request->validate(['fotos' => ['required', 'array', 'min:1'], ...array_slice(GestionarEvidenciasPosventa::reglas(), 1)]);
        /** @var User $usuario */
        $usuario = $request->user();
        /** @var list<UploadedFile> $fotos */
        $fotos = array_values($request->file('fotos', []));
        $evidencias->adjuntar($reclamacion, $fotos, $usuario);

        return $this->volver($reclamacion, 'Evidencia adjuntada.');
    }

    private function volver(ReclamacionGarantia $reclamacion, string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('admin.posventa.garantias.show', $reclamacion);
    }
}
