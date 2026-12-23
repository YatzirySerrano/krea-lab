<?php

namespace App\Http\Controllers\Admin\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\PuntoVenta\GestionarSesionesCaja;
use App\Enums\EstadoVentaMostrador;
use App\Enums\MetodoPago;
use App\Enums\TipoMovimientoCaja;
use App\Enums\TipoPagoMostrador;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PuntoVenta\AbrirSesionCajaRequest;
use App\Http\Requests\Admin\PuntoVenta\CerrarSesionCajaRequest;
use App\Http\Requests\Admin\PuntoVenta\MovimientoCajaRequest;
use App\Models\Caja;
use App\Models\CuentaFinanciera;
use App\Models\MovimientoCaja;
use App\Models\PagoSesionCaja;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\VentaSesionCaja;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sesiones de caja: historial, apertura, movimientos de efectivo, detalle con efectivo esperado y corte.
 * Un cajero solo ve y opera sus sesiones; `punto_venta.cortes.consultar` ve todas.
 */
class SesionCajaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SesionCaja::class);
        /** @var User $usuario */
        $usuario = $request->user();
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:abierta,cerrada'],
            'caja_id' => ['nullable', 'integer'],
        ]);
        $todas = $usuario->can('punto_venta.cortes.consultar');

        $sesiones = SesionCaja::query()
            ->with(['caja:id,nombre', 'usuario:id,name'])
            ->when(! $todas, fn (Builder $q) => $q->where('usuario_id', $usuario->id))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['caja_id'] ?? null, fn (Builder $q, int|string $caja) => $q->where('caja_id', (int) $caja))
            ->orderByDesc('abierta_en')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (SesionCaja $s): array => [
                'id' => $s->id,
                'folio' => $s->folio,
                'caja' => $s->caja->nombre,
                'cajero' => $s->usuario->name,
                'abierta_en' => Formato::fechaHora($s->abierta_en),
                'cerrada_en' => Formato::fechaHora($s->cerrada_en),
                'estado' => $s->estado->value,
                'estado_etiqueta' => $s->estado->etiqueta(),
                'diferencia_centavos' => $s->diferencia_centavos,
            ]);

        return Inertia::render('admin/punto-venta/sesiones/Index', [
            'sesiones' => $sesiones,
            'filtros' => ['estado' => $filtros['estado'] ?? '', 'caja_id' => (string) ($filtros['caja_id'] ?? '')],
            'cajas' => Caja::query()->orderBy('nombre')->get(['id', 'nombre'])->map(fn (Caja $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre]),
            'cajasDisponibles' => $usuario->can('create', SesionCaja::class)
                ? Caja::query()->where('activa', true)->whereDoesntHave('sesionAbierta')->orderBy('nombre')->get(['id', 'nombre'])
                    ->map(fn (Caja $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre])
                : [],
            'sesionPropia' => SesionCaja::query()->where('usuario_abierto_id', $usuario->id)->value('id'),
            'puedeAbrir' => $usuario->can('create', SesionCaja::class),
        ]);
    }

    public function store(AbrirSesionCajaRequest $request, GestionarSesionesCaja $sesiones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $sesion = $sesiones->abrir(
            Caja::query()->findOrFail($request->integer('caja_id')),
            $usuario,
            Importe::aCentavos($request->string('fondo')->toString()),
            $request->string('clave_idempotencia')->toString(),
            $request->filled('notas') ? $request->string('notas')->trim()->toString() : null,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "Sesión {$sesion->folio} abierta."]);

        return $usuario->can('punto_venta.vender') ? to_route('admin.punto-venta.mostrador') : to_route('admin.punto-venta.sesiones.show', $sesion);
    }

    public function show(Request $request, SesionCaja $sesion, GestionarSesionesCaja $sesiones): Response
    {
        Gate::authorize('view', $sesion);
        /** @var User $usuario */
        $usuario = $request->user();
        $sesion->load(['caja.cuentaEfectivo', 'usuario:id,name', 'cerradaPor:id,name']);

        $pagos = PagoSesionCaja::query()->where('sesion_caja_id', $sesion->id)->get();
        $movimientos = MovimientoCaja::query()->with(['cuentaContraparte:id,nombre', 'creador:id,name'])->where('sesion_caja_id', $sesion->id)->orderBy('id')->get();
        $sumaMovimientos = fn (TipoMovimientoCaja $tipo): int => (int) $movimientos->where('tipo', $tipo)->sum('monto_centavos');
        $sumaPagos = fn (TipoPagoMostrador $tipo, ?MetodoPago $metodo = null): int => (int) $pagos->where('tipo', $tipo)->when($metodo, fn ($c) => $c->where('metodo', $metodo))->sum('monto_centavos');

        $cobrosEfectivo = $sumaPagos(TipoPagoMostrador::Cobro, MetodoPago::Efectivo);
        $reembolsosEfectivo = $sumaPagos(TipoPagoMostrador::Reembolso, MetodoPago::Efectivo);
        $calculado = $sesion->fondo_inicial_centavos + $cobrosEfectivo - $reembolsosEfectivo
            + $sumaMovimientos(TipoMovimientoCaja::Entrada) - $sumaMovimientos(TipoMovimientoCaja::Salida);
        $esperado = $sesion->estaAbierta() ? $sesiones->saldoActual($sesion->caja->cuentaEfectivo) : (int) $sesion->efectivo_esperado_centavos;

        $metodos = collect(MetodoPago::cases())->map(fn (MetodoPago $m): array => [
            'metodo' => $m->etiqueta(),
            'cobrado_centavos' => $sumaPagos(TipoPagoMostrador::Cobro, $m),
            'reembolsado_centavos' => $sumaPagos(TipoPagoMostrador::Reembolso, $m),
        ])->filter(fn (array $f): bool => $f['cobrado_centavos'] > 0 || $f['reembolsado_centavos'] > 0)->values();

        return Inertia::render('admin/punto-venta/sesiones/Detalle', [
            'sesion' => [
                'id' => $sesion->id,
                'folio' => $sesion->folio,
                'caja' => $sesion->caja->nombre,
                'cuenta' => $sesion->caja->cuentaEfectivo->nombre,
                'cajero' => $sesion->usuario->name,
                'estado' => $sesion->estado->value,
                'estado_etiqueta' => $sesion->estado->etiqueta(),
                'abierta' => $sesion->estaAbierta(),
                'abierta_en' => Formato::fechaHora($sesion->abierta_en),
                'cerrada_en' => Formato::fechaHora($sesion->cerrada_en),
                'cerrada_por' => $sesion->cerradaPor?->name,
                'notas_apertura' => $sesion->notas_apertura,
                'notas_cierre' => $sesion->notas_cierre,
                'arqueo' => $sesion->arqueo,
            ],
            'efectivo' => [
                'saldo_apertura_centavos' => $sesion->saldo_apertura_centavos,
                'fondo_inicial_centavos' => $sesion->fondo_inicial_centavos,
                'cobros_centavos' => $cobrosEfectivo,
                'reembolsos_centavos' => $reembolsosEfectivo,
                'entradas_centavos' => $sumaMovimientos(TipoMovimientoCaja::Entrada),
                'salidas_centavos' => $sumaMovimientos(TipoMovimientoCaja::Salida),
                'otros_centavos' => $sesion->estaAbierta() ? $esperado - $calculado : (int) $sesion->efectivo_esperado_centavos - $calculado,
                'esperado_centavos' => $esperado,
                'contado_centavos' => $sesion->efectivo_contado_centavos,
                'diferencia_centavos' => $sesion->diferencia_centavos,
            ],
            'metodos' => $metodos,
            'movimientos' => $movimientos->map(fn (MovimientoCaja $m): array => [
                'id' => $m->id,
                'fecha' => Formato::fechaHora($m->created_at),
                'tipo' => $m->tipo->value,
                'tipo_etiqueta' => $m->tipo->etiqueta(),
                'suma' => $m->tipo->sumaAlEfectivo(),
                'monto_centavos' => $m->monto_centavos,
                'motivo' => $m->motivo,
                'cuenta' => $m->cuentaContraparte?->nombre,
                'usuario' => $m->creador?->name,
            ]),
            'tickets' => VentaSesionCaja::query()->with('venta:id,folio,total_centavos,reconocida_en,cliente_id', 'venta.cliente:id,nombre')
                ->where('sesion_caja_id', $sesion->id)->orderByDesc('id')->get()
                ->map(fn (VentaSesionCaja $v): array => [
                    'id' => $v->id,
                    'folio' => $v->venta->folio,
                    'fecha' => Formato::fechaHora($v->venta->reconocida_en),
                    'cliente' => $v->venta->cliente->nombre ?? 'Público en general',
                    'total_centavos' => $v->venta->total_centavos,
                    'estado' => $v->estado->value,
                    'estado_etiqueta' => $v->estado->etiqueta(),
                    'cancelada' => $v->estado === EstadoVentaMostrador::Cancelada,
                ]),
            'cuentas' => CuentaFinanciera::query()->where('activa', true)->whereKeyNot($sesion->caja->cuenta_efectivo_id)->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (CuentaFinanciera $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre]),
            'permisos' => [
                'mover' => $usuario->can('moverEfectivo', $sesion),
                'cerrar' => $usuario->can('cerrar', $sesion),
                'vender' => $usuario->can('vender', $sesion),
            ],
        ]);
    }

    public function movimiento(MovimientoCajaRequest $request, SesionCaja $sesion, GestionarSesionesCaja $sesiones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $movimiento = $sesiones->registrarMovimiento(
            $sesion,
            TipoMovimientoCaja::from($request->string('tipo')->toString()),
            Importe::aCentavos($request->string('monto')->toString()),
            CuentaFinanciera::query()->findOrFail($request->integer('cuenta_contraparte_id')),
            $request->string('motivo')->trim()->toString(),
            $usuario,
            $request->string('clave_idempotencia')->toString(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$movimiento->tipo->etiqueta()} registrada."]);

        return to_route('admin.punto-venta.sesiones.show', $sesion);
    }

    public function cerrar(CerrarSesionCajaRequest $request, SesionCaja $sesion, GestionarSesionesCaja $sesiones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cerrada = $sesiones->cerrar(
            $sesion,
            $usuario,
            Importe::aCentavosOpcional($request->input('contado')),
            $request->string('clave_idempotencia')->toString(),
            $request->arqueo(),
            $request->filled('notas') ? $request->string('notas')->trim()->toString() : null,
        );
        $diferencia = (int) $cerrada->diferencia_centavos;
        $detalle = match (true) {
            $diferencia < 0 => ' Faltante de $'.Importe::aPesos(-$diferencia).'.',
            $diferencia > 0 => ' Sobrante de $'.Importe::aPesos($diferencia).'.',
            default => ' Sin diferencias.',
        };
        Inertia::flash('toast', ['type' => $diferencia === 0 ? 'success' : 'warning', 'message' => "Corte de {$cerrada->folio} registrado.{$detalle}"]);

        return to_route('admin.punto-venta.sesiones.show', $sesion);
    }
}
