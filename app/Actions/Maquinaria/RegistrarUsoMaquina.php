<?php

namespace App\Actions\Maquinaria;

use App\Enums\EstadoMaquina;
use App\Enums\FuenteUsoMaquina;
use App\Models\Maquina;
use App\Models\RegistroUsoMaquina;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra o anula uso de máquina, mantiene el horómetro y evalúa las alertas preventivas.
 *
 * Contrato para el bloque de órdenes de producción:
 *   app(RegistrarUsoMaquina::class)->ejecutar($maquina, $inicio, $fin, FuenteUsoMaquina::OrdenProduccion, $ordenProduccion, null, $usuario);
 * El uso de producción exige máquina disponible (`Maquina::estaDisponible()`); el manual se acepta en cualquier
 * estado salvo `baja` (p. ej. pruebas durante un mantenimiento).
 */
class RegistrarUsoMaquina
{
    public function __construct(private readonly EvaluarAlertasMantenimiento $alertas) {}

    public function ejecutar(
        Maquina $maquina,
        CarbonInterface $inicio,
        CarbonInterface $fin,
        FuenteUsoMaquina $fuente = FuenteUsoMaquina::Manual,
        ?Model $origen = null,
        ?string $notas = null,
        ?User $usuario = null,
    ): RegistroUsoMaquina {
        if ($fin->lessThanOrEqualTo($inicio)) {
            throw ValidationException::withMessages(['fin' => 'El fin del uso debe ser posterior al inicio.']);
        }

        if ($fin->greaterThan(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['fin' => 'No se registra uso en el futuro.']);
        }

        $minutos = Decimal::dividir((string) $inicio->diffInSeconds($fin, true), '60', Decimal::ESCALA_CANTIDAD);

        $registro = DB::transaction(function () use ($maquina, $inicio, $fin, $fuente, $origen, $notas, $usuario, $minutos): RegistroUsoMaquina {
            /** @var Maquina $bloqueada */
            $bloqueada = Maquina::query()->lockForUpdate()->findOrFail($maquina->id);

            if ($bloqueada->estado === EstadoMaquina::Baja) {
                throw ValidationException::withMessages(['maquina' => 'La máquina está dada de baja.']);
            }

            if ($fuente === FuenteUsoMaquina::OrdenProduccion && ! $bloqueada->estaDisponible()) {
                throw ValidationException::withMessages(['maquina' => "La máquina está «{$bloqueada->estado->etiqueta()}» y no acepta producción."]);
            }

            $registro = RegistroUsoMaquina::query()->create([
                'maquina_id' => $bloqueada->id,
                'inicio' => $inicio,
                'fin' => $fin,
                'minutos' => $minutos,
                'fuente' => $fuente,
                'origen_type' => $origen?->getMorphClass(),
                'origen_id' => $origen?->getKey(),
                'notas' => $notas,
                'registrado_por' => $usuario?->id,
            ]);

            $this->recalcularHorometro($bloqueada);
            $maquina->setRawAttributes($bloqueada->getAttributes(), true);

            return $registro;
        });

        $this->alertas->paraMaquina($maquina->refresh());

        return $registro;
    }

    public function anular(RegistroUsoMaquina $registro, string $motivo, ?User $usuario = null): RegistroUsoMaquina
    {
        DB::transaction(function () use ($registro, $motivo, $usuario): void {
            /** @var Maquina $maquina */
            $maquina = Maquina::query()->lockForUpdate()->findOrFail($registro->maquina_id);
            /** @var RegistroUsoMaquina $bloqueado */
            $bloqueado = RegistroUsoMaquina::query()->lockForUpdate()->findOrFail($registro->id);

            if ($bloqueado->anulado_en !== null) {
                throw ValidationException::withMessages(['registro' => 'El registro ya estaba anulado.']);
            }

            $bloqueado->forceFill(['anulado_en' => now(), 'anulado_por' => $usuario?->id, 'motivo_anulacion' => $motivo])->save();
            $this->recalcularHorometro($maquina);
            $registro->setRawAttributes($bloqueado->getAttributes(), true);
        });

        return $registro;
    }

    /**
     * horómetro = inicial + Σ minutos vigentes / 60 (recalculado completo para no acumular errores).
     */
    private function recalcularHorometro(Maquina $maquina): void
    {
        $minutos = '0';

        foreach ($maquina->usos()->vigentes()->pluck('minutos') as $valor) {
            $minutos = Decimal::sumar($minutos, Decimal::normalizar(is_numeric($valor) ? $valor : '0'));
        }

        $horas = Decimal::sumar($maquina->horometro_inicial_horas, Decimal::dividir($minutos, '60', Decimal::ESCALA_COSTO), Decimal::ESCALA_CANTIDAD);

        $maquina->forceFill(['horometro_horas' => $horas])->saveQuietly();
    }
}
