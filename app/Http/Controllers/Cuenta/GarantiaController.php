<?php

namespace App\Http\Controllers\Cuenta;

use App\Actions\Posventa\GestionarEvidenciasPosventa;
use App\Actions\Posventa\GestionarGarantias;
use App\Enums\EstadoReclamacionGarantia;
use App\Enums\OrigenPosventa;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Cuenta\Concerns\ClienteDelPortal;
use App\Http\Requests\Posventa\ReclamarGarantiaRequest;
use App\Models\EvidenciaPosventa;
use App\Models\Garantia;
use App\Models\PoliticaPosventa;
use App\Models\ReclamacionGarantia;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal: garantías del cliente y sus reclamaciones. Filtrado siempre por el cliente del usuario.
 */
class GarantiaController extends Controller
{
    use ClienteDelPortal, PresentaPosventa;

    public function __construct(private readonly GestionarGarantias $garantias) {}

    public function index(Request $request): Response
    {
        $cliente = $this->clienteDe($request);
        $garantias = [];
        $reclamaciones = [];

        if ($cliente !== null) {
            $this->garantias->asegurarDeCliente($cliente);
            $garantias = Garantia::query()
                ->with(['venta:id,folio', 'reclamaciones'])
                ->where('cliente_id', $cliente->id)
                ->orderByDesc('vence_en')
                ->limit(200)
                ->get()
                ->map(fn (Garantia $g): array => [
                    ...$this->garantiaFila($g),
                    'reclamable' => $g->estaVigente()
                        && ! $g->reclamaciones->contains(fn (ReclamacionGarantia $r): bool => in_array($r->estado, EstadoReclamacionGarantia::activos(), true))
                        && Decimal::esPositivo($this->garantias->cantidadReclamable($g)),
                ])
                ->values()
                ->all();
            $reclamaciones = ReclamacionGarantia::query()
                ->with(['cliente:id,nombre', 'garantia:id,descripcion'])
                ->where('cliente_id', $cliente->id)
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (ReclamacionGarantia $r): array => $this->reclamacionFila($r))
                ->values()
                ->all();
        }

        return Inertia::render('cuenta/garantias/Index', [
            'garantias' => $garantias,
            'reclamaciones' => $reclamaciones,
            'politica' => PoliticaPosventa::vigente()->politica_garantias,
        ]);
    }

    public function store(ReclamarGarantiaRequest $request, GestionarEvidenciasPosventa $evidencias): RedirectResponse
    {
        $cliente = $this->clienteRequerido($request);
        /** @var User $usuario */
        $usuario = $request->user();
        $garantia = Garantia::query()->where('cliente_id', $cliente->id)->findOrFail($request->integer('garantia_id'));

        $reclamacion = $this->garantias->reclamar(
            $garantia, OrigenPosventa::Portal, $request->string('cantidad')->toString(), $request->string('descripcion_falla')->toString(),
            $usuario, $request->string('clave_idempotencia')->toString(),
        );

        if ($reclamacion->wasRecentlyCreated) {
            $evidencias->adjuntar($reclamacion, $request->fotos(), $usuario);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Recibimos tu reclamación {$reclamacion->folio}."]);

        return to_route('cuenta.garantias.show', $reclamacion);
    }

    public function show(ReclamacionGarantia $reclamacion): Response
    {
        Gate::authorize('verComoCliente', $reclamacion);

        return Inertia::render('cuenta/garantias/Detalle', [
            'reclamacion' => $this->reclamacionDetalle($reclamacion, paraCliente: true),
            'eventos' => $this->lineaTiempo($reclamacion, paraCliente: true),
            'evidencias' => $this->evidenciasDe($reclamacion, fn (EvidenciaPosventa $e): string => route('cuenta.garantias.evidencias', [$reclamacion, $e])),
        ]);
    }

    public function evidencia(Request $request, ReclamacionGarantia $reclamacion, EvidenciaPosventa $evidencia, GestionarEvidenciasPosventa $evidencias): StreamedResponse
    {
        Gate::authorize('verComoCliente', $reclamacion);
        abort_unless($evidencia->evidenciable_type === $reclamacion->getMorphClass() && $evidencia->evidenciable_id === $reclamacion->id, 404);
        /** @var User $usuario */
        $usuario = $request->user();

        return $evidencias->descargar($evidencia, $usuario);
    }
}
