<?php

namespace App\Actions\Finanzas;

use App\Enums\AccionPeriodo;
use App\Enums\EstadoPeriodoFinanciero;
use App\Models\EventoPeriodoFinanciero;
use App\Models\PeriodoFinanciero;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cierre y reapertura de periodos (FINANCIAL_RULES §10). Cerrar guarda una instantánea de indicadores en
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

            $resumen = $this->indicadores->resumen(RangoComercial::mes($periodo->anio, $periodo->mes));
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
