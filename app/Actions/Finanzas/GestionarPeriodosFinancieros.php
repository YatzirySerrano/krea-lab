<?php

namespace App\Actions\Finanzas;

use App\Enums\AccionPeriodo;
use App\Enums\EstadoPago;
use App\Enums\EstadoPeriodoFinanciero;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\TipoPago;
use App\Models\EventoPasarela;
use App\Models\EventoPeriodoFinanciero;
use App\Models\Pago;
use App\Models\PeriodoFinanciero;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cierre y reapertura de periodos (FINANCIAL_RULES §10). Cerrar exige no tener partidas por conciliar y guarda una instantánea de indicadores en
 * `periodos_financieros.resumen` y en el historial (las anteriores se conservan). Reabrir exige motivo y queda en
 * la bitácora; el permiso sensible y la 2FA del ERP se verifican en la ruta.
 */
class GestionarPeriodosFinancieros
{
    public function __construct(
        private readonly IndicadoresFinancieros $indicadores,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function cerrar(PeriodoFinanciero $periodo, User $usuario): PeriodoFinanciero
    {
        return DB::transaction(function () use ($periodo, $usuario): PeriodoFinanciero {
            /** @var PeriodoFinanciero $periodo */
            $periodo = PeriodoFinanciero::query()->whereKey($periodo->id)->lockForUpdate()->firstOrFail();
            $anterior = $periodo->estado;
            $anterior->asegurarTransicionA(EstadoPeriodoFinanciero::Cerrado);

            if ($anterior === EstadoPeriodoFinanciero::Cerrado) {
                throw ValidationException::withMessages(['estado' => 'El periodo ya está cerrado.']);
            }

            if ($periodo->termina_en->isFuture()) {
                throw ValidationException::withMessages(['estado' => 'No se puede cerrar un periodo que aún no termina.']);
            }

            $rango = RangoComercial::mes($periodo->anio, $periodo->mes);
            $this->asegurarSinPendientesDeConciliar($periodo, $rango);

            $resumen = $this->indicadores->resumen($rango);
            $ahora = CarbonImmutable::now();

            $periodo->forceFill([
                'estado' => EstadoPeriodoFinanciero::Cerrado,
                'cerrado_por' => $usuario->id,
                'cerrado_en' => $ahora,
                'resumen' => $resumen,
            ])->save();

            $this->evento($periodo, AccionPeriodo::Cerrar, $usuario, null, $resumen);
            $this->auditoria->registrar('cerrar_periodo', 'finanzas', $periodo, ['estado' => $anterior->value], ['estado' => 'cerrado'], "Cierre del periodo {$this->nombre($periodo)}", usuario: $usuario);

            return $periodo;
        });
    }

    /**
     * Partidas «por conciliar» del periodo (§10) que impiden cerrarlo:
     *
     * - Pagos registrados del periodo con saldo sin aplicar que no son anticipos identificados: cobros sin pedido ni
     *   cliente (dinero no identificado) y pagos de cualquier otro tipo (p. ej. a proveedor) que no se aplicaron a su
     *   documento. Los anticipos y saldos a favor de un cliente o pedido son pasivos legítimos y no bloquean.
     * - Eventos de la pasarela fechados en el periodo que quedaron en error (un cobro o reembolso de Openpay que no se
     *   registró en el ERP).
     *
     * @throws ValidationException
     */
    private function asegurarSinPendientesDeConciliar(PeriodoFinanciero $periodo, RangoComercial $rango): void
    {
        $pagos = Pago::query()
            ->where('periodo_financiero_id', $periodo->id)
            ->where('estado', EstadoPago::Registrado)
            ->where('saldo_no_aplicado_centavos', '>', 0)
            ->where(fn (Builder $q) => $q
                ->where('tipo', '!=', TipoPago::CobroCliente)
                ->orWhere(fn (Builder $cobro) => $cobro->whereNull('pedido_id')->whereNull('contraparte_id')))
            ->orderBy('id')
            ->pluck('folio');

        if ($pagos->isNotEmpty()) {
            throw ValidationException::withMessages(['estado' => 'Hay pagos sin aplicar por conciliar en el periodo ('.$pagos->take(5)->implode(', ').($pagos->count() > 5 ? '…' : '').'): aplícalos a su documento o cliente antes de cerrar.']);
        }

        $eventos = EventoPasarela::query()
            ->where('estado_procesamiento', EstadoProcesamientoEvento::Error)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $f) => $f->where('fecha_evento', '>=', $rango->desde)->where('fecha_evento', '<', $rango->hasta))
                ->orWhere(fn (Builder $f) => $f->whereNull('fecha_evento')->where('created_at', '>=', $rango->desde)->where('created_at', '<', $rango->hasta)))
            ->count();

        if ($eventos > 0) {
            throw ValidationException::withMessages(['estado' => "Hay {$eventos} evento(s) de la pasarela en error en el periodo: concílialos antes de cerrar."]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function reabrir(PeriodoFinanciero $periodo, string $motivo, User $usuario): PeriodoFinanciero
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'El motivo es obligatorio para reabrir un periodo.']);
        }

        return DB::transaction(function () use ($periodo, $motivo, $usuario): PeriodoFinanciero {
            /** @var PeriodoFinanciero $periodo */
            $periodo = PeriodoFinanciero::query()->whereKey($periodo->id)->lockForUpdate()->firstOrFail();
            $periodo->estado->asegurarTransicionA(EstadoPeriodoFinanciero::Reabierto);

            if ($periodo->estado !== EstadoPeriodoFinanciero::Cerrado) {
                throw ValidationException::withMessages(['estado' => 'Solo se reabren periodos cerrados.']);
            }

            $periodo->forceFill(['estado' => EstadoPeriodoFinanciero::Reabierto])->save();
            $this->evento($periodo, AccionPeriodo::Reabrir, $usuario, $motivo, null);
            $this->auditoria->registrar('reabrir_periodo', 'finanzas', $periodo, ['estado' => 'cerrado'], ['estado' => 'reabierto'], "Reapertura del periodo {$this->nombre($periodo)}", $motivo, usuario: $usuario);

            return $periodo;
        });
    }

    /**
     * @param  array<string, mixed>|null  $resumen
     */
    private function evento(PeriodoFinanciero $periodo, AccionPeriodo $accion, User $usuario, ?string $motivo, ?array $resumen): void
    {
        EventoPeriodoFinanciero::query()->forceCreate([
            'periodo_financiero_id' => $periodo->id,
            'accion' => $accion,
            'motivo' => $motivo,
            'resumen' => $resumen,
            'usuario_id' => $usuario->id,
            'ocurrio_en' => CarbonImmutable::now(),
        ]);
    }

    private function nombre(PeriodoFinanciero $periodo): string
    {
        return sprintf('%02d/%d', $periodo->mes, $periodo->anio);
    }
}
