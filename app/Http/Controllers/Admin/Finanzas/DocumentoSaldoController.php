<?php

namespace App\Http\Controllers\Admin\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\CancelarDocumentoSaldo;
use App\Actions\Finanzas\PagarDocumento;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Actions\Finanzas\RegistrarGasto;
use App\Enums\NaturalezaDocumento;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finanzas\MotivoRequest;
use App\Http\Requests\Admin\Finanzas\RegistrarGastoRequest;
use App\Http\Requests\Admin\Finanzas\RegistrarPagoRequest;
use App\Models\AplicacionPago;
use App\Models\DocumentoSaldo;
use App\Models\Proveedor;
use App\Models\User;
use App\Models\Venta;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cuentas por cobrar, por pagar y préstamos con antigüedad de saldos (`IndicadoresFinancieros::antiguedadSaldos`),
 * pago o cobro de un documento y registro de gastos.
 */
class DocumentoSaldoController extends Controller
{
    use PresentaRegistros;

    public function index(Request $request, IndicadoresFinancieros $indicadores): Response
    {
        Gate::authorize('viewAny', DocumentoSaldo::class);
        $datos = $request->validate(['naturaleza' => ['nullable', Rule::enum(NaturalezaDocumento::class)]]);
        $naturaleza = NaturalezaDocumento::tryFrom($datos['naturaleza'] ?? '') ?? NaturalezaDocumento::PorCobrar;

        return Inertia::render('admin/finanzas/documentos/Index', [
            'naturaleza' => $naturaleza->value,
            'naturalezas' => NaturalezaDocumento::opciones(),
            'antiguedad' => $indicadores->antiguedadSaldos($naturaleza),
            'recientes' => DocumentoSaldo::query()
                ->with(['categoria:id,nombre', 'contraparte'])
                ->where('naturaleza', $naturaleza)
                ->orderByDesc('fecha_documento')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (DocumentoSaldo $d): array => $this->documentoFila($d)),
            'puedeRegistrarGasto' => $request->user()?->can('finanzas.gastos.registrar') ?? false,
        ]);
    }

    public function show(Request $request, DocumentoSaldo $documento): Response
    {
        Gate::authorize('view', $documento);
        /** @var User $usuario */
        $usuario = $request->user();
        $documento->load(['categoria', 'contraparte', 'aplicaciones.pago:id,folio,fecha_pago,cuenta_financiera_id', 'aplicaciones.pago.cuenta:id,nombre', 'origen']);

        return Inertia::render('admin/finanzas/documentos/Detalle', [
            'documento' => [
                ...$this->documentoFila($documento),
                'subtotal_centavos' => $documento->subtotal_centavos,
                'impuesto_centavos' => $documento->impuesto_centavos,
                'referencia_externa' => $documento->referencia_externa,
                'origen_tipo' => $documento->origen_type,
                'origen_id' => $documento->origen_id,
                'motivo_cancelacion' => $documento->motivo_cancelacion,
                'revierte_a_id' => $documento->revierte_a_id,
            ],
            'aplicaciones' => $documento->aplicaciones->map(fn (AplicacionPago $a): array => [
                'id' => $a->id,
                'pago_id' => $a->pago_id,
                'pago' => $a->pago->folio ?? '—',
                'cuenta' => $a->pago->cuenta->nombre ?? '—',
                'fecha' => Formato::fechaHora($a->aplicado_en),
                'monto_centavos' => $a->monto_centavos,
            ]),
            'permisos' => [
                'pagar' => $usuario->can('pagar', $documento),
                'cobrar' => $usuario->can('cobrar', $documento),
                'cancelar' => $usuario->can('cancelar', $documento),
            ],
            'opciones' => ['cuentas' => $this->opcionesCuentas(), 'metodos' => $this->opcionesMetodos(), 'hoy' => $this->hoyComercial()],
        ]);
    }

    public function pagar(RegistrarPagoRequest $request, DocumentoSaldo $documento, PagarDocumento $pagar, RegistrarCobroCliente $cobrar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $datos = $request->datosPago();
        $clave = 'manual:'.$datos['clave'];

        $pedido = $documento->origen instanceof Venta ? $documento->origen->pedido : null;

        $pago = $documento->naturaleza === NaturalezaDocumento::PorCobrar
            ? $cobrar->ejecutar($datos['cuenta'], $datos['metodo'], $datos['monto'], $datos['fecha'], $clave, $usuario, pedido: $pedido, documento: $documento, referencia: $datos['referencia'], notas: $datos['notas'])
            : $pagar->ejecutar($documento, $datos['cuenta'], $datos['metodo'], $datos['monto'], $datos['fecha'], $clave, $usuario, $datos['referencia']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Pago {$pago->folio} registrado."]);

        return to_route('admin.finanzas.documentos.show', $documento);
    }

    public function cancelar(MotivoRequest $request, DocumentoSaldo $documento, CancelarDocumentoSaldo $cancelar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cancelar->ejecutar($documento, $request->motivo(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Documento {$documento->folio} cancelado con reversa."]);

        return to_route('admin.finanzas.documentos.show', $documento);
    }

    public function crearGasto(): Response
    {
        Gate::authorize('finanzas.gastos.registrar');

        return Inertia::render('admin/finanzas/documentos/Gasto', [
            'categorias' => $this->opcionesCategoriasGasto(),
            'proveedores' => Proveedor::query()->where('activo', true)->orderBy('nombre_comercial')->get(['id', 'nombre_comercial'])
                ->map(fn (Proveedor $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre_comercial]),
            'cuentas' => $this->opcionesCuentas(),
            'metodos' => $this->opcionesMetodos(),
            'hoy' => $this->hoyComercial(),
        ]);
    }

    public function guardarGasto(RegistrarGastoRequest $request, RegistrarGasto $gastos): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $vencimiento = $request->filled('fecha_vencimiento') ? CarbonImmutable::parse($request->string('fecha_vencimiento')->toString()) : null;
        $documento = $gastos->ejecutar(
            $request->categoria(),
            $request->string('concepto')->toString(),
            RangoComercial::instanteDe($request->string('fecha')->toString()),
            Importe::aCentavos($request->string('subtotal')->toString()),
            Importe::aCentavosOpcional($request->input('impuesto')) ?? 0,
            $usuario,
            $request->proveedor(),
            $vencimiento,
            $request->filled('referencia_externa') ? $request->string('referencia_externa')->toString() : null,
            $request->pagoContado(),
            claveIdempotencia: 'manual:'.$request->string('clave_idempotencia')->toString(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "Gasto {$documento->folio} registrado."]);

        return to_route('admin.finanzas.documentos.show', $documento);
    }
}
