<?php

namespace App\Http\Controllers\Admin\Tienda;

use App\Actions\Tienda\ReembolsarPagoEnPasarela;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\MetodoIntentoPago;
use App\Enums\MotivoReembolso;
use App\Http\Controllers\Controller;
use App\Jobs\ProcesarEventoPasarela;
use App\Models\EventoPasarela;
use App\Models\IntentoPago;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $reembolsados = Reembolso::query()->whereNotNull('pago_origen_id')->pluck('pago_origen_id')->all();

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
            ->through(fn (IntentoPago $intento): array => [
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
                'reembolsable' => $intento->metodo === MetodoIntentoPago::Tarjeta && $intento->estado === EstadoIntentoPago::Completado
                    && $intento->pago !== null && ! in_array($intento->pago->id, $reembolsados, true),
            ]);

        return Inertia::render('admin/tienda/intentos/Index', [
            'intentos' => $intentos,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'estados' => EstadoIntentoPago::opciones(),
            'motivos' => MotivoReembolso::opciones(),
            'puedeReembolsar' => $request->user()?->can('finanzas.reembolsos.autorizar') ?? false,
        ]);
    }

    public function reembolsar(Request $request, IntentoPago $intento, ReembolsarPagoEnPasarela $reembolsar): RedirectResponse
    {
        Gate::authorize('finanzas.reembolsos.autorizar');
        $datos = $request->validate([
            'monto_centavos' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', Rule::enum(MotivoReembolso::class)],
            'descripcion' => ['required', 'string', 'max:250'],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();
        $reembolso = $reembolsar->ejecutar($intento, (int) $datos['monto_centavos'], MotivoReembolso::from($datos['motivo']), $datos['descripcion'], $usuario);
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
