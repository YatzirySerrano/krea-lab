<?php

namespace App\Actions\Maquinaria;

use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoMaquina;
use App\Models\Maquina;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Único punto de cambio del estado operativo de una máquina. Audita estado anterior, nuevo y motivo.
 * `baja` es final y exige no tener mantenimientos abiertos; no se vuelve a `operativa` con un mantenimiento en proceso.
 */
class CambiarEstadoMaquina
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function ejecutar(Maquina $maquina, EstadoMaquina $destino, string $motivo, ?User $usuario = null, bool $desdeMantenimiento = false): Maquina
    {
        return DB::transaction(function () use ($maquina, $destino, $motivo, $usuario, $desdeMantenimiento): Maquina {
            /** @var Maquina $bloqueada */
            $bloqueada = Maquina::query()->lockForUpdate()->findOrFail($maquina->id);
            $origen = $bloqueada->estado;

            if ($origen === $destino) {
                return $bloqueada;
            }

            if (! $origen->puedeTransicionarA($destino)) {
                throw ValidationException::withMessages(['estado' => "Una máquina en estado «{$origen->etiqueta()}» no puede cambiar a «{$destino->etiqueta()}»."]);
            }

            $abiertos = $bloqueada->mantenimientos()->whereIn('estado', [EstadoMantenimiento::Programado->value, EstadoMantenimiento::EnProceso->value]);

            if ($destino === EstadoMaquina::Baja && $abiertos->exists()) {
                throw ValidationException::withMessages(['estado' => 'Completa o cancela los mantenimientos abiertos antes de dar de baja la máquina.']);
            }

            if (! $desdeMantenimiento && $destino === EstadoMaquina::Operativa && $bloqueada->tieneMantenimientoEnProceso()) {
                throw ValidationException::withMessages(['estado' => 'La máquina tiene un mantenimiento en proceso: complétalo o cancélalo para volver a operar.']);
            }

            $bloqueada->forceFill(['estado' => $destino])->saveQuietly();

            $this->auditoria->registrar(
                accion: 'cambiar_estado',
                modulo: 'maquinaria',
                entidad: $bloqueada,
                valoresAnteriores: ['estado' => $origen->value],
                valoresNuevos: ['estado' => $destino->value],
                descripcion: "Máquina {$bloqueada->codigo}: {$origen->etiqueta()} → {$destino->etiqueta()}",
                motivo: $motivo,
                usuario: $usuario,
            );

            $maquina->setRawAttributes($bloqueada->getAttributes(), true);

            return $bloqueada;
        });
    }
}
