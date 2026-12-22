<?php

namespace App\Http\Controllers\Admin\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\GestionarTransferenciasInternas;
use App\Actions\Finanzas\RegistrarFinanciamiento;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finanzas\MotivoRequest;
use App\Http\Requests\Admin\Finanzas\RegistrarFinanciamientoRequest;
use App\Http\Requests\Admin\Finanzas\RegistrarTransferenciaRequest;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\TransferenciaInterna;
use App\Models\User;
use App\Services\Finanzas\RangoComercial;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Transferencias entre cuentas propias (neutras: no son ingreso ni gasto) y financiamiento (préstamos,
 * aportaciones y retiros de capital, fuera de resultados).
 */
class TesoreriaController extends Controller
{
    use PresentaRegistros;

    public function transferencias(Request $request): Response
    {
        Gate::authorize('viewAny', TransferenciaInterna::class);
        /** @var User $usuario */
        $usuario = $request->user();

        $transferencias = TransferenciaInterna::query()
            ->with(['cuentaOrigen:id,nombre', 'cuentaDestino:id,nombre'])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(25)
            ->through(fn (TransferenciaInterna $t): array => [
                'id' => $t->id,
                'folio' => $t->folio,
                'fecha' => Formato::fechaHora($t->fecha),
                'origen' => $t->cuentaOrigen->nombre ?? '—',
                'destino' => $t->cuentaDestino->nombre ?? '—',
                'monto_centavos' => $t->monto_centavos,
                'motivo' => $t->motivo,
                'estado' => $t->estado->value,
                'estado_etiqueta' => $t->estado->etiqueta(),
                'es_reversa' => $t->revierte_a_id !== null,
                'puede_cancelar' => $usuario->can('cancelar', $t),
            ]);

        return Inertia::render('admin/finanzas/Transferencias', [
            'transferencias' => $transferencias,
            'cuentas' => $this->opcionesCuentas(),
            'puedeRegistrar' => $usuario->can('create', TransferenciaInterna::class),
            'hoy' => $this->hoyComercial(),
        ]);
    }

    public function registrarTransferencia(RegistrarTransferenciaRequest $request, GestionarTransferenciasInternas $transferencias): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $fecha = $request->filled('fecha') ? RangoComercial::instanteDe($request->string('fecha')->toString()) : CarbonImmutable::now();
        $transferencia = $transferencias->registrar(
            CuentaFinanciera::query()->findOrFail($request->integer('cuenta_origen_id')),
            CuentaFinanciera::query()->findOrFail($request->integer('cuenta_destino_id')),
            Importe::aCentavos($request->string('monto')->toString()),
            $fecha,
            'manual:'.$request->string('clave_idempotencia')->toString(),
            $usuario,
            $request->filled('motivo') ? $request->string('motivo')->toString() : null,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->folio} registrada."]);

        return to_route('admin.finanzas.transferencias.index');
    }

    public function cancelarTransferencia(MotivoRequest $request, TransferenciaInterna $transferencia, GestionarTransferenciasInternas $transferencias): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $transferencias->cancelar($transferencia, $request->motivo(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->folio} cancelada con reversa."]);

        return to_route('admin.finanzas.transferencias.index');
    }

    public function financiamiento(Request $request): Response
    {
        Gate::authorize('finanzas.pagos.consultar');

        return Inertia::render('admin/finanzas/Financiamiento', [
            'prestamos' => DocumentoSaldo::query()->with('categoria:id,nombre')->where('naturaleza', NaturalezaDocumento::Prestamo)->whereNull('revierte_a_id')
                ->orderByDesc('fecha_documento')->get()->map(fn (DocumentoSaldo $d): array => $this->documentoFila($d)),
            'movimientosCapital' => Pago::query()->with('cuenta:id,nombre')
                ->whereIn('tipo', [TipoPago::AportacionCapital, TipoPago::RetiroCapital])
                ->where('estado', EstadoPago::Registrado)
                ->orderByDesc('fecha_pago')->limit(50)->get()->map(fn (Pago $p): array => $this->pagoFila($p)),
            'cuentas' => $this->opcionesCuentas(),
            'metodos' => $this->opcionesMetodos(),
            'puedeRegistrar' => $request->user()?->can('finanzas.financiamiento.registrar') ?? false,
            'hoy' => $this->hoyComercial(),
        ]);
    }

    public function registrarFinanciamiento(RegistrarFinanciamientoRequest $request, RegistrarFinanciamiento $financiamiento): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cuenta = CuentaFinanciera::query()->findOrFail($request->integer('cuenta_financiera_id'));
        $monto = Importe::aCentavos($request->string('monto')->toString());
        $fecha = $request->filled('fecha') ? RangoComercial::instanteDe($request->string('fecha')->toString()) : CarbonImmutable::now();
        $metodo = MetodoPago::from($request->string('metodo')->toString());
        $clave = 'manual:'.$request->string('clave_idempotencia')->toString();
        $referencia = $request->filled('referencia') ? $request->string('referencia')->toString() : null;

        $mensaje = match ($request->string('tipo')->toString()) {
            'prestamo' => 'Préstamo '.$financiamiento->recibirPrestamo(
                $cuenta, $monto, $fecha, $request->string('concepto')->toString(), $clave, $usuario, $metodo,
                $request->filled('fecha_vencimiento') ? CarbonImmutable::parse($request->string('fecha_vencimiento')->toString()) : null,
                $referencia,
            )->folio.' registrado.',
            'aportacion' => 'Aportación '.$financiamiento->registrarAportacion($cuenta, $monto, $fecha, $clave, $usuario, $metodo, $referencia)->folio.' registrada.',
            default => 'Retiro '.$financiamiento->registrarRetiro($cuenta, $monto, $fecha, $clave, $usuario, $metodo, $referencia)->folio.' registrado.',
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('admin.finanzas.financiamiento.index');
    }
}
