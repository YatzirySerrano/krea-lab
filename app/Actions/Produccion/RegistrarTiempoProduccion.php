<?php

namespace App\Actions\Produccion;

use App\Actions\Maquinaria\RegistrarUsoMaquina;
use App\Enums\EstadoActividadEmpleado;
use App\Enums\FuenteUsoMaquina;
use App\Enums\TipoTiempoProduccion;
use App\Models\ActividadEmpleado;
use App\Models\Empleado;
use App\Models\Maquina;
use App\Models\OperacionReceta;
use App\Models\OrdenProduccion;
use App\Models\RegistroUsoMaquina;
use App\Models\TiempoOrdenProduccion;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tiempos reales de una OP en proceso o pausada.
 *
 * - Máquina: exige una operación de la versión congelada con tipo de máquina y una máquina de ese tipo; registra el
 *   uso con `RegistrarUsoMaquina` (fuente `orden_produccion`, origen la OP), que exige máquina disponible y mueve el
 *   horómetro y las alertas preventivas.
 * - Mano de obra: exige un empleado activo; la actividad del empleado (`actividades_empleado.asignable` = OP) se
 *   crea o reutiliza y queda en proceso.
 * - Anular: el tiempo nunca se borra; se anula con motivo (y su uso de máquina también).
 */
class RegistrarTiempoProduccion
{
    public function __construct(private readonly RegistrarUsoMaquina $usos) {}

    /**
     * @throws ValidationException
     */
    public function registrar(
        OrdenProduccion $orden,
        TipoTiempoProduccion $tipo,
        CarbonInterface $inicio,
        CarbonInterface $fin,
        User $usuario,
        ?OperacionReceta $operacion = null,
        ?Maquina $maquina = null,
        ?Empleado $empleado = null,
        ?string $notas = null,
    ): TiempoOrdenProduccion {
        if ($fin->lessThanOrEqualTo($inicio)) {
            throw ValidationException::withMessages(['fin' => 'El fin debe ser posterior al inicio.']);
        }

        if ($fin->greaterThan(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['fin' => 'No se registra tiempo en el futuro.']);
        }

        return DB::transaction(function () use ($orden, $tipo, $inicio, $fin, $usuario, $operacion, $maquina, $empleado, $notas): TiempoOrdenProduccion {
            /** @var OrdenProduccion $bloqueada */
            $bloqueada = OrdenProduccion::query()->lockForUpdate()->findOrFail($orden->id);

            if (! $bloqueada->estado->admiteAvance()) {
                throw ValidationException::withMessages(['estado' => 'Los tiempos se registran con la orden en proceso o pausada.']);
            }

            if ($operacion !== null && $operacion->version_receta_id !== $bloqueada->version_receta_id) {
                throw ValidationException::withMessages(['operacion_receta_id' => 'La operación no pertenece a la versión de receta de la orden.']);
            }

            $minutos = Decimal::dividir((string) $inicio->diffInSeconds($fin, true), '60', Decimal::ESCALA_CANTIDAD);
            $uso = null;
            $actividad = null;

            if ($tipo === TipoTiempoProduccion::Maquina) {
                [$maquina, $uso] = $this->registrarUsoMaquina($bloqueada, $operacion, $maquina, $inicio, $fin, $usuario);
            } else {
                $actividad = $this->actividadDe($bloqueada, $empleado, $usuario, EstadoActividadEmpleado::EnProceso);
            }

            $tiempo = new TiempoOrdenProduccion;
            $tiempo->forceFill([
                'orden_produccion_id' => $bloqueada->id,
                'tipo' => $tipo,
                'operacion_receta_id' => $operacion?->id,
                'maquina_id' => $maquina?->id,
                'empleado_id' => $empleado?->id,
                'registro_uso_maquina_id' => $uso?->id,
                'actividad_empleado_id' => $actividad?->id,
                'inicio' => $inicio,
                'fin' => $fin,
                'minutos' => $minutos,
                'notas' => $notas,
                'registrado_por' => $usuario->id,
            ])->save();

            return $tiempo;
        });
    }

    /**
     * Asigna un empleado a la OP (actividad pendiente) antes de registrar su tiempo.
     *
     * @throws ValidationException
     */
    public function asignarEmpleado(OrdenProduccion $orden, Empleado $empleado, User $usuario): ActividadEmpleado
    {
        if ($orden->estado->esFinal()) {
            throw ValidationException::withMessages(['estado' => 'La orden ya está cerrada.']);
        }

        return DB::transaction(fn (): ActividadEmpleado => $this->actividadDe($orden, $empleado, $usuario, EstadoActividadEmpleado::Pendiente));
    }

    /**
     * @throws ValidationException
     */
    public function anular(TiempoOrdenProduccion $tiempo, string $motivo, User $usuario): TiempoOrdenProduccion
    {
        return DB::transaction(function () use ($tiempo, $motivo, $usuario): TiempoOrdenProduccion {
            /** @var TiempoOrdenProduccion $bloqueado */
            $bloqueado = TiempoOrdenProduccion::query()->with('orden')->lockForUpdate()->findOrFail($tiempo->id);

            if ($bloqueado->anulado_en !== null) {
                throw ValidationException::withMessages(['tiempo' => 'El tiempo ya estaba anulado.']);
            }

            if (! $bloqueado->orden->estado->admiteAvance()) {
                throw ValidationException::withMessages(['estado' => 'Solo se anulan tiempos de una orden en proceso o pausada.']);
            }

            if ($bloqueado->registro_uso_maquina_id !== null) {
                $this->usos->anular(RegistroUsoMaquina::query()->findOrFail($bloqueado->registro_uso_maquina_id), "Tiempo anulado en la orden {$bloqueado->orden->folio}: {$motivo}", $usuario);
            }

            $bloqueado->forceFill(['anulado_en' => now(), 'anulado_por' => $usuario->id, 'motivo_anulacion' => $motivo])->save();
            $tiempo->setRawAttributes($bloqueado->getAttributes(), true);

            return $tiempo;
        });
    }

    /**
     * @return array{0: Maquina, 1: RegistroUsoMaquina}
     */
    private function registrarUsoMaquina(OrdenProduccion $orden, ?OperacionReceta $operacion, ?Maquina $maquina, CarbonInterface $inicio, CarbonInterface $fin, User $usuario): array
    {
        if ($operacion === null || $operacion->tipo_maquina_id === null) {
            throw ValidationException::withMessages(['operacion_receta_id' => 'Indica la operación de máquina de la receta.']);
        }

        $maquina ??= $operacion->maquina_id !== null ? Maquina::query()->find($operacion->maquina_id) : null;
        $maquina ??= $orden->maquina_id !== null ? Maquina::query()->find($orden->maquina_id) : null;

        if ($maquina === null) {
            throw ValidationException::withMessages(['maquina_id' => 'Indica la máquina utilizada.']);
        }

        if ($maquina->tipo_maquina_id !== $operacion->tipo_maquina_id) {
            throw ValidationException::withMessages(['maquina_id' => 'La máquina no es del tipo que pide la operación.']);
        }

        $uso = $this->usos->ejecutar($maquina, $inicio, $fin, FuenteUsoMaquina::OrdenProduccion, $orden, "Orden {$orden->folio}: {$operacion->nombre}", $usuario);

        return [$maquina, $uso];
    }

    private function actividadDe(OrdenProduccion $orden, ?Empleado $empleado, User $usuario, EstadoActividadEmpleado $estado): ActividadEmpleado
    {
        if ($empleado === null) {
            throw ValidationException::withMessages(['empleado_id' => 'Indica el empleado.']);
        }

        if (! $empleado->estaActivo()) {
            throw ValidationException::withMessages(['empleado_id' => 'El empleado no está activo.']);
        }

        /** @var ActividadEmpleado|null $actividad */
        $actividad = $orden->actividades()
            ->where('empleado_id', $empleado->id)
            ->whereIn('estado', [EstadoActividadEmpleado::Pendiente->value, EstadoActividadEmpleado::EnProceso->value])
            ->lockForUpdate()
            ->first();

        if ($actividad === null) {
            $orden->loadMissing('producto');
            $actividad = new ActividadEmpleado([
                'empleado_id' => $empleado->id,
                'titulo' => mb_substr("Orden {$orden->folio}: {$orden->producto->nombre}", 0, 160),
                'fecha' => now()->toDateString(),
                'fecha_limite' => $orden->fecha_compromiso?->toDateString(),
                'asignada_por' => $usuario->id,
            ]);
            $actividad->estado = $estado;
            $actividad->asignable()->associate($orden);
            $actividad->save();
        } elseif ($estado === EstadoActividadEmpleado::EnProceso && $actividad->estado !== EstadoActividadEmpleado::EnProceso) {
            $actividad->forceFill(['estado' => EstadoActividadEmpleado::EnProceso])->save();
        }

        return $actividad;
    }
}
