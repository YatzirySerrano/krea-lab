<?php

namespace App\Http\Controllers\Admin\Tienda;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Actions\Tienda\ReembolsarPagoEnPasarela;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\EstadoReembolso;
use App\Enums\MetodoIntentoPago;
use App\Enums\MotivoReembolso;
use App\Http\Controllers\Controller;
use App\Jobs\ProcesarEventoPasarela;
use App\Models\DocumentoSaldo;
use App\Models\EventoPasarela;
use App\Models\IntentoPago;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Intentos de pago y eventos de la pasarela. Los eventos son de solo lectura (sin carga útil: solo tipo, cargo,
 * estado y error); con `tienda.eventos_pasarela.reintentar` un evento en error se vuelve a procesar, lo que de
 * nuevo consulta el cargo al API. Reembolsar un cobro con tarjeta exige `finanzas.reembolsos.autorizar`.
 */
class PagosEnLineaController extends Controller
{
    public function intentos(Request $request): Response
    {
        Gate::authorize('tienda.pasarela.consultar');
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoIntentoPago::class)],
        ]);

        $reembolsos = Reembolso::query()->where('estado', '!=', EstadoReembolso::Fallido)->get(['id', 'pago_origen_id', 'estado', 'id_reembolso_pasarela', 'monto_centavos'])->keyBy('pago_origen_id');

        $intentos = IntentoPago::query()
            ->with(['pedido:id,folio', 'pago:id,intento_pago_id,folio,monto_centavos'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('orden_id_pasarela', 'like', "%{$buscar}%")
                ->orWhere('id_cargo_pasarela', 'like', "%{$buscar}%")
                ->orWhereHas('pedido', fn (Builder $q) => $q->where('folio', 'like', '%'.mb_strtoupper($buscar).'%'))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (IntentoPago $intento): array => $this->filaIntento($intento, $reembolsos));

        return Inertia::render('admin/tienda/intentos/Index', [
            'intentos' => $intentos,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'estados' => EstadoIntentoPago::opciones(),
            'motivos' => MotivoReembolso::opciones(),
            'puedeReembolsar' => $request->user()?->can('finanzas.reembolsos.autorizar') ?? false,
        ]);
    }

    /**
     * @param  Collection<int|string, Reembolso>  $reembolsos  Reembolsos no fallidos por cobro de origen.
     * @return array<string, mixed>
     */
    private function filaIntento(IntentoPago $intento, Collection $reembolsos): array
    {
        $reembolso = $intento->pago !== null ? $reembolsos->get($intento->pago->id) : null;
        $reembolsable = $intento->metodo === MetodoIntentoPago::Tarjeta && $intento->estado === EstadoIntentoPago::Completado
            && $intento->pago !== null && $reembolso === null;

        return [
            'id' => $intento->id,
            'pedido_id' => $intento->pedido_id,
            'folio' => $intento->pedido->folio,
            'pasarela' => $intento->pasarela->value,
            'metodo' => $intento->metodo->etiqueta(),
            'estado' => $intento->estado->value,
            'estado_etiqueta' => $intento->estado->etiqueta(),
            'monto_centavos' => $intento->monto_centavos,
            'orden' => $intento->orden_id_pasarela,
            'cargo' => $intento->id_cargo_pasarela,
            'codigo_error' => $intento->codigo_error,
            'creado' => Formato::fechaHora($intento->created_at),
            'confirmado' => Formato::fechaHora($intento->confirmado_en),
            'pago_folio' => $intento->pago?->folio,
            'reembolsable' => $reembolsable,
            'reembolso_pendiente' => $reembolso !== null && $reembolso->estado === EstadoReembolso::Solicitado
                ? ['id' => $reembolso->id, 'monto_centavos' => $reembolso->monto_centavos, 'confirmado_en_pasarela' => $reembolso->id_reembolso_pasarela !== null]
                : null,
            'notas_credito' => $reembolsable ? $this->notasCreditoDelCobro($intento->pago) : [],
        ];
    }

    /**
     * Notas de crédito con saldo pendiente que el cobro puede liquidar (mismo cliente y venta del pedido del cobro).
     *
     * @return list<array{valor: string, etiqueta: string}>
     */
    private function notasCreditoDelCobro(Pago $pago): array
    {
        if ($pago->pedido_id === null) {
            return [];
        }

        return array_values(NotaCredito::query()
            ->whereHas('venta', fn (Builder $q) => $q->where('pedido_id', $pago->pedido_id))
            ->orderBy('id')
            ->get()
            ->filter(fn (NotaCredito $nota): bool => RegistrarReembolso::motivoNotaNoCorresponde($nota, $pago) === null
                && (int) DocumentoSaldo::query()->where('origen_type', $nota->getMorphClass())->where('origen_id', $nota->id)->value('saldo_centavos') < 0)
            ->map(fn (NotaCredito $nota): array => ['valor' => (string) $nota->id, 'etiqueta' => "{$nota->folio} · $".Importe::aPesos($nota->total_centavos)])
            ->all());
    }

    /**
     * Valida la solicitud (incluida la correspondencia de la nota de crédito con el cobro) antes de que la Action
     * reserve el reembolso y llame a la pasarela.
     */
    public function reembolsar(Request $request, IntentoPago $intento, ReembolsarPagoEnPasarela $reembolsar): RedirectResponse
    {
        Gate::authorize('finanzas.reembolsos.autorizar');
        $datos = $request->validate([
            'monto_centavos' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', Rule::enum(MotivoReembolso::class)],
            'descripcion' => ['required', 'string', 'max:250'],
            'nota_credito_id' => ['nullable', 'integer', Rule::exists('notas_credito', 'id')],
            'clave_idempotencia' => ['required', 'string', 'uuid'],
        ]);

        $nota = isset($datos['nota_credito_id']) ? NotaCredito::query()->whereKey((int) $datos['nota_credito_id'])->firstOrFail() : null;
        $pago = Pago::query()->where('intento_pago_id', $intento->id)->first();

        if ($nota !== null && $pago !== null && ($motivo = RegistrarReembolso::motivoNotaNoCorresponde($nota, $pago)) !== null) {
            throw ValidationException::withMessages(['nota_credito_id' => $motivo]);
        }

        /** @var User $usuario */
        $usuario = $request->user();
        $reembolso = $reembolsar->ejecutar($intento, (int) $datos['monto_centavos'], MotivoReembolso::from($datos['motivo']), $datos['descripcion'], $usuario, $datos['clave_idempotencia'], $nota);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Reembolso #{$reembolso->id} registrado."]);

        return back();
    }

    /**
     * Completa un reembolso que quedó `solicitado` (la pasarela lo aplicó y falló el registro, o no hubo respuesta):
     * nunca vuelve a llamar a la pasarela sin antes consultar el cargo.
     */
    public function completarReembolso(Request $request, IntentoPago $intento, ReembolsarPagoEnPasarela $reembolsar): RedirectResponse
    {
        Gate::authorize('finanzas.reembolsos.autorizar');
        $pendiente = Reembolso::query()
            ->where('estado', EstadoReembolso::Solicitado)
            ->whereIn('pago_origen_id', Pago::query()->where('intento_pago_id', $intento->id)->select('id'))
            ->first();

        if ($pendiente === null) {
            throw ValidationException::withMessages(['intento' => 'Este cobro no tiene un reembolso pendiente.']);
        }

        /** @var User $usuario */
        $usuario = $request->user();
        $reembolso = $reembolsar->reanudarPendiente($pendiente, $intento, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Reembolso #{$reembolso->id} registrado."]);

        return back();
    }

    public function eventos(Request $request): Response
    {
        Gate::authorize('tienda.eventos_pasarela.consultar');
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoProcesamientoEvento::class)],
        ]);

        $eventos = EventoPasarela::query()
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('tipo', 'like', "%{$buscar}%")
                ->orWhere('id_cargo_pasarela', 'like', "%{$buscar}%")))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado_procesamiento', $estado))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (EventoPasarela $evento): array => [
                'id' => $evento->id,
                'pasarela' => $evento->pasarela->value,
                'tipo' => $evento->tipo,
                'cargo' => $evento->id_cargo_pasarela,
                'estado' => $evento->estado_procesamiento->value,
                'estado_etiqueta' => $evento->estado_procesamiento->etiqueta(),
                'error' => $evento->error,
                'recibido' => Formato::fechaHora($evento->created_at),
                'procesado' => Formato::fechaHora($evento->procesado_en),
            ]);

        return Inertia::render('admin/tienda/eventos/Index', [
            'eventos' => $eventos,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'estados' => EstadoProcesamientoEvento::opciones(),
            'puedeReintentar' => $request->user()?->can('tienda.eventos_pasarela.reintentar') ?? false,
        ]);
    }

    public function reintentar(Request $request, EventoPasarela $evento, RegistradorAuditoria $auditoria): RedirectResponse
    {
        Gate::authorize('tienda.eventos_pasarela.reintentar');

        if ($evento->estado_procesamiento !== EstadoProcesamientoEvento::Error) {
            throw ValidationException::withMessages(['evento' => 'Solo se reintentan eventos con error.']);
        }

        $evento->forceFill(['estado_procesamiento' => EstadoProcesamientoEvento::Pendiente, 'error' => null, 'procesado_en' => null])->save();
        $auditoria->registrar('reintentar_evento_pasarela', 'tienda', $evento, ['estado_procesamiento' => 'error'], ['estado_procesamiento' => 'pendiente'], "Reintento del evento {$evento->tipo}");
        ProcesarEventoPasarela::dispatch($evento->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'El evento se volvió a procesar.']);

        return back();
    }
}
