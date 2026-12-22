<?php

namespace App\Http\Controllers\Admin\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\CancelarPago;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\MotivoReembolso;
use App\Enums\TipoPago;
use App\Http\Controllers\Admin\Comercial\VentaController;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finanzas\MotivoRequest;
use App\Http\Requests\Admin\Finanzas\RegistrarReembolsoRequest;
use App\Models\AplicacionPago;
use App\Models\CuentaFinanciera;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pagos (entradas y salidas de dinero). No se editan ni borran: se cancelan con reversa.
 */
class PagoController extends Controller
{
    use PresentaRegistros;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Pago::class);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'tipo' => ['nullable', Rule::enum(TipoPago::class)],
            'cuenta' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::enum(EstadoPago::class)],
        ]);

        $pagos = Pago::query()
            ->with('cuenta:id,nombre')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $b) => $q->where(fn (Builder $q) => $q->where('folio', 'like', '%'.mb_strtoupper($b).'%')->orWhere('referencia', 'like', "%{$b}%")))
            ->when($filtros['tipo'] ?? null, fn (Builder $q, string $v) => $q->where('tipo', $v))
            ->when($filtros['cuenta'] ?? null, fn (Builder $q, int|string $v) => $q->where('cuenta_financiera_id', $v))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $v) => $q->where('estado', $v))
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Pago $p): array => $this->pagoFila($p));

        return Inertia::render('admin/finanzas/pagos/Index', [
            'pagos' => $pagos,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'tipo' => $filtros['tipo'] ?? '',
                'cuenta' => (string) ($filtros['cuenta'] ?? ''),
                'estado' => $filtros['estado'] ?? '',
            ],
            'tipos' => TipoPago::opciones(),
            'estados' => EstadoPago::opciones(),
            'cuentas' => CuentaFinanciera::query()->orderBy('nombre')->get()->map(fn (CuentaFinanciera $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre]),
        ]);
    }

    public function show(Request $request, Pago $pago): Response
    {
        Gate::authorize('view', $pago);
        /** @var User $usuario */
        $usuario = $request->user();
        $pago->load(['cuenta', 'categoria:id,nombre', 'pedido:id,folio,cliente_id', 'aplicaciones.documento', 'reembolsos.pagoSalida:id,folio', 'creador:id,name', 'contraparte']);
        $notas = $pago->pedido_id === null ? collect() : NotaCredito::query()
            ->whereHas('venta', fn (Builder $q) => $q->where('pedido_id', $pago->pedido_id))
            ->get(['id', 'folio', 'total_centavos']);

        return Inertia::render('admin/finanzas/pagos/Detalle', [
            'pago' => [
                ...$this->pagoFila($pago),
                'categoria' => $pago->categoria->nombre ?? '—',
                'pedido' => $pago->pedido?->only(['id', 'folio']),
                'contraparte' => $this->nombreContraparte($pago->contraparte),
                'notas' => $pago->notas,
                'motivo_cancelacion' => $pago->motivo_cancelacion,
                'registrado_por' => $pago->creador?->name,
                'reversa_id' => Pago::query()->where('revierte_a_id', $pago->id)->value('id'),
                'revierte_a_id' => $pago->revierte_a_id,
            ],
            'aplicaciones' => $pago->aplicaciones->map(fn (AplicacionPago $a): array => [
                'id' => $a->id,
                'documento_id' => $a->documento_saldo_id,
                'documento' => $a->documento->folio ?? '—',
                'concepto' => $a->documento->concepto ?? '—',
                'fecha' => Formato::fechaHora($a->aplicado_en),
                'monto_centavos' => $a->monto_centavos,
                'estado' => $a->estado->value,
            ]),
            'reembolsos' => $pago->reembolsos->map(fn (Reembolso $r): array => [
                'id' => $r->id,
                'pago' => $r->pagoSalida->folio ?? '—',
                'pago_id' => $r->pago_salida_id,
                'motivo' => $r->motivo->etiqueta(),
                'monto_centavos' => $r->monto_centavos,
                'estado' => $r->estado->etiqueta(),
            ]),
            'permisos' => ['cancelar' => $usuario->can('cancelar', $pago), 'reembolsar' => $usuario->can('reembolsar', $pago)],
            'opciones' => [
                'motivos' => MotivoReembolso::opciones(),
                'notas' => $notas->map(fn (NotaCredito $n): array => ['valor' => (string) $n->id, 'etiqueta' => "{$n->folio} · ".Importe::aPesos($n->total_centavos)])->values(),
                'cuentas' => $this->opcionesCuentas(),
                'metodos' => $this->opcionesMetodos(),
            ],
        ]);
    }

    public function comprobante(Pago $pago, ServicioConfiguracion $configuracion): Response
    {
        Gate::authorize('view', $pago);
        $pago->load(['cuenta', 'pedido:id,folio', 'contraparte']);

        return Inertia::render('admin/finanzas/pagos/Comprobante', [
            'pago' => [...$this->pagoFila($pago), 'pedido' => $pago->pedido?->folio, 'contraparte' => $this->nombreContraparte($pago->contraparte)],
            'emisor' => array_intersect_key($configuracion->grupo('empresa'), array_flip(['nombre_comercial', 'razon_social', 'rfc', 'domicilio_fiscal', 'telefono', 'correo_contacto'])),
            'leyenda' => VentaController::LEYENDA_NO_CFDI,
        ]);
    }

    public function cancelar(MotivoRequest $request, Pago $pago, CancelarPago $cancelar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cancelar->ejecutar($pago, $request->motivo(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Pago {$pago->folio} cancelado con reversa."]);

        return to_route('admin.finanzas.pagos.show', $pago);
    }

    public function reembolsar(RegistrarReembolsoRequest $request, Pago $pago, RegistrarReembolso $reembolsos): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $reembolso = $reembolsos->ejecutar(
            $pago,
            Importe::aCentavos($request->string('monto')->toString()),
            MotivoReembolso::from($request->string('motivo')->toString()),
            $usuario,
            'manual:'.$request->string('clave_idempotencia')->toString(),
            $request->notaCredito(),
            $request->filled('cuenta_financiera_id') ? CuentaFinanciera::query()->find($request->integer('cuenta_financiera_id')) : null,
            $request->filled('metodo') ? MetodoPago::from($request->string('metodo')->toString()) : null,
            descripcion: $request->string('descripcion')->toString(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reembolso registrado.']);

        return to_route('admin.finanzas.pagos.show', $reembolso->pago_origen_id);
    }
}
