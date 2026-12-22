<?php

namespace App\Actions\Maquinaria;

use App\Enums\EstadoAlertaMantenimiento;
use App\Enums\EstadoMaquina;
use App\Enums\MotivoAlertaMantenimiento;
use App\Models\AlertaMantenimiento;
use App\Models\Maquina;
use App\Models\PlanMantenimiento;
use App\Models\User;
use App\Notifications\AlertaMantenimientoPreventivo;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

/**
 * Genera alertas preventivas sin duplicados (una abierta por plan, garantizada por índice único).
 *
 * Vence por horas cuando  horas_desde_base ≥ cada_horas × (1 − aviso%)  y por días cuando
 * días_desde_base ≥ cada_dias × (1 − aviso%). Se ejecuta al registrar uso y a diario con `krea:revisar-mantenimientos`.
 */
class EvaluarAlertasMantenimiento
{
    /**
     * @return int Alertas nuevas generadas.
     */
    public function todas(?CarbonInterface $hoy = null): int
    {
        $nuevas = 0;

        Maquina::query()
            ->where('estado', '!=', EstadoMaquina::Baja->value)
            ->whereHas('planes', fn ($q) => $q->where('activo', true))
            ->chunkById(100, function ($maquinas) use (&$nuevas, $hoy): void {
                foreach ($maquinas as $maquina) {
                    $nuevas += $this->paraMaquina($maquina, $hoy);
                }
            });

        return $nuevas;
    }

    /**
     * @return int Alertas nuevas generadas.
     */
    public function paraMaquina(Maquina $maquina, ?CarbonInterface $hoy = null): int
    {
        if ($maquina->estado === EstadoMaquina::Baja) {
            return 0;
        }

        $hoy ??= now();
        $nuevas = 0;

        foreach ($maquina->planes()->where('activo', true)->get() as $plan) {
            $vencimiento = $this->vencimiento($plan, $maquina, $hoy);

            if ($vencimiento === null) {
                continue;
            }

            [$motivo, $mensaje] = $vencimiento;
            $abierta = AlertaMantenimiento::query()->where('plan_abierto_id', $plan->id)->first();

            if ($abierta !== null) {
                if ($abierta->mensaje !== $mensaje || $abierta->motivo !== $motivo) {
                    $abierta->update(['mensaje' => $mensaje, 'motivo' => $motivo]);
                }

                continue;
            }

            try {
                $alerta = AlertaMantenimiento::query()->create([
                    'maquina_id' => $maquina->id,
                    'plan_mantenimiento_id' => $plan->id,
                    'plan_abierto_id' => $plan->id,
                    'motivo' => $motivo,
                    'mensaje' => $mensaje,
                    'estado' => EstadoAlertaMantenimiento::Abierta,
                    'generada_en' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $nuevas++;
            $this->notificar($alerta, $maquina);
        }

        return $nuevas;
    }

    /**
     * @return array{0: MotivoAlertaMantenimiento, 1: string}|null
     */
    public function vencimiento(PlanMantenimiento $plan, Maquina $maquina, CarbonInterface $hoy): ?array
    {
        $factor = Decimal::restar('1', Decimal::dividir($plan->aviso_anticipado_porcentaje, '100', Decimal::ESCALA_COSTO), Decimal::ESCALA_COSTO);
        $porHoras = false;
        $porDias = false;
        $detalles = [];

        if ($plan->cada_horas !== null && Decimal::esPositivo($plan->cada_horas)) {
            $horas = Decimal::restar($maquina->horometro_horas, $plan->horometro_base_horas);
            $umbral = Decimal::multiplicar($plan->cada_horas, $factor, Decimal::ESCALA_COSTO);
            $porHoras = Decimal::comparar($horas, $umbral) >= 0;
            $detalles[] = 'llevas '.$this->texto($horas).' de '.$this->texto($plan->cada_horas).' h de uso';
        }

        if ($plan->cada_dias !== null && $plan->cada_dias > 0) {
            $dias = (int) $plan->fecha_base->copy()->startOfDay()->diffInDays($hoy->copy()->startOfDay(), true);
            $umbral = Decimal::multiplicar((string) $plan->cada_dias, $factor, Decimal::ESCALA_COSTO);
            $porDias = Decimal::comparar((string) $dias, $umbral) >= 0;
            $detalles[] = "han pasado {$dias} de {$plan->cada_dias} días";
        }

        if (! $porHoras && ! $porDias) {
            return null;
        }

        $motivo = match (true) {
            $porHoras && $porDias => MotivoAlertaMantenimiento::HorasYDias,
            $porHoras => MotivoAlertaMantenimiento::Horas,
            default => MotivoAlertaMantenimiento::Dias,
        };

        return [$motivo, mb_substr("{$maquina->nombre}: «{$plan->descripcion}» — ".implode('; ', $detalles).'.', 0, 255)];
    }

    private function texto(string $decimal): string
    {
        return rtrim(rtrim(Decimal::normalizar($decimal, 2), '0'), '.');
    }

    private function notificar(AlertaMantenimiento $alerta, Maquina $maquina): void
    {
        $destinatarios = User::query()
            ->where('activo', true)
            ->get()
            ->filter(fn (User $usuario): bool => $usuario->can('maquinaria.mantenimientos.consultar'));

        Notification::send($destinatarios, new AlertaMantenimientoPreventivo($alerta, $maquina));
    }
}
