<?php

namespace App\Actions\Maquinaria;

use App\Enums\EstadoAlertaMantenimiento;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoMaquina;
use App\Enums\TipoMantenimiento;
use App\Models\AlertaMantenimiento;
use App\Models\MantenimientoMaquina;
use App\Models\Maquina;
use App\Models\PlanMantenimiento;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de mantenimientos e incidencias.
 *
 * - Iniciar pone la máquina `en_mantenimiento` (recuerda el estado anterior).
 * - Una incidencia que deja la máquina fuera de servicio la pasa a `fuera_de_servicio` al reportarse.
 * - Completar o cancelar restaura el estado anterior si ya no quedan mantenimientos en proceso.
 * - Completar un preventivo con plan reinicia la base del plan y atiende sus alertas abiertas.
 */
class GestionarMantenimientos
{
    public function __construct(
        private readonly CambiarEstadoMaquina $estados,
        private readonly EvaluarAlertasMantenimiento $alertas,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  array{tipo: string, titulo: string, descripcion?: string|null, programado_para?: string|null, plan_mantenimiento_id?: int|null, proveedor_servicio?: string|null, notas?: string|null}  $datos
     */
    public function programar(Maquina $maquina, array $datos, User $usuario, ?AlertaMantenimiento $alerta = null): MantenimientoMaquina
    {
        $this->asegurarNoBaja($maquina);

        if (isset($datos['plan_mantenimiento_id']) && ! $maquina->planes()->whereKey($datos['plan_mantenimiento_id'])->exists()) {
            throw ValidationException::withMessages(['plan_mantenimiento_id' => 'El plan no pertenece a esta máquina.']);
        }

        return DB::transaction(function () use ($maquina, $datos, $usuario, $alerta): MantenimientoMaquina {
            $mantenimiento = new MantenimientoMaquina([
                ...$datos,
                'maquina_id' => $maquina->id,
                'es_incidencia' => false,
                'creado_por' => $usuario->id,
            ]);
            $mantenimiento->estado = EstadoMantenimiento::Programado;

            if ($alerta !== null) {
                $mantenimiento->plan_mantenimiento_id ??= $alerta->plan_mantenimiento_id;
            }

            $mantenimiento->save();

            return $mantenimiento;
        });
    }

    /**
     * @param  array{titulo: string, descripcion?: string|null, deja_fuera_servicio?: bool}  $datos
     */
    public function reportarIncidencia(Maquina $maquina, array $datos, User $usuario): MantenimientoMaquina
    {
        $this->asegurarNoBaja($maquina);

        return DB::transaction(function () use ($maquina, $datos, $usuario): MantenimientoMaquina {
            $mantenimiento = new MantenimientoMaquina([
                'maquina_id' => $maquina->id,
                'tipo' => TipoMantenimiento::Correctivo,
                'es_incidencia' => true,
                'titulo' => $datos['titulo'],
                'descripcion' => $datos['descripcion'] ?? null,
                'programado_para' => now()->toDateString(),
                'creado_por' => $usuario->id,
            ]);
            $mantenimiento->estado = EstadoMantenimiento::Programado;

            if (($datos['deja_fuera_servicio'] ?? false) && $maquina->estado === EstadoMaquina::Operativa) {
                $mantenimiento->estado_maquina_anterior = $maquina->estado;
                $this->estados->ejecutar($maquina, EstadoMaquina::FueraDeServicio, "Incidencia: {$datos['titulo']}", $usuario, true);
            }

            $mantenimiento->save();

            return $mantenimiento;
        });
    }

    public function iniciar(MantenimientoMaquina $mantenimiento, User $usuario): MantenimientoMaquina
    {
        return DB::transaction(function () use ($mantenimiento, $usuario): MantenimientoMaquina {
            $bloqueado = $this->bloquear($mantenimiento, EstadoMantenimiento::EnProceso);
            $maquina = $bloqueado->maquina;
            $this->asegurarNoBaja($maquina);

            $bloqueado->estado_maquina_anterior ??= $maquina->estado;
            $bloqueado->estado = EstadoMantenimiento::EnProceso;
            $bloqueado->inicio = now();
            $bloqueado->save();

            $this->estados->ejecutar($maquina, EstadoMaquina::EnMantenimiento, "Inicio de mantenimiento: {$bloqueado->titulo}", $usuario, true);

            return $this->sincronizar($mantenimiento, $bloqueado);
        });
    }

    /**
     * @param  array{costo_refacciones_centavos?: int|null, costo_servicio_centavos?: int|null, proveedor_servicio?: string|null, refacciones_usadas?: string|null, notas?: string|null, horometro_horas?: string|null}  $datos
     */
    public function completar(MantenimientoMaquina $mantenimiento, array $datos, User $usuario): MantenimientoMaquina
    {
        $resultado = DB::transaction(function () use ($mantenimiento, $datos, $usuario): MantenimientoMaquina {
            $bloqueado = $this->bloquear($mantenimiento, EstadoMantenimiento::Completado);
            $maquina = $bloqueado->maquina;

            $bloqueado->fill(array_filter([
                'costo_refacciones_centavos' => $datos['costo_refacciones_centavos'] ?? null,
                'costo_servicio_centavos' => $datos['costo_servicio_centavos'] ?? null,
                'proveedor_servicio' => $datos['proveedor_servicio'] ?? null,
                'refacciones_usadas' => $datos['refacciones_usadas'] ?? null,
                'notas' => $datos['notas'] ?? null,
            ], fn ($valor) => $valor !== null));
            $bloqueado->estado = EstadoMantenimiento::Completado;
            $bloqueado->inicio ??= now();
            $bloqueado->fin = now();
            $bloqueado->horometro_horas = $datos['horometro_horas'] ?? $maquina->horometro_horas;
            $bloqueado->completado_por = $usuario->id;
            $bloqueado->save();

            if ($bloqueado->plan_mantenimiento_id !== null) {
                /** @var PlanMantenimiento $plan */
                $plan = PlanMantenimiento::query()->lockForUpdate()->findOrFail($bloqueado->plan_mantenimiento_id);
                $plan->update(['horometro_base_horas' => $bloqueado->horometro_horas, 'fecha_base' => now()->toDateString()]);

                AlertaMantenimiento::query()->where('plan_abierto_id', $plan->id)->get()
                    ->each(fn (AlertaMantenimiento $alerta) => $alerta->cerrar(EstadoAlertaMantenimiento::Atendida, $usuario, $bloqueado));
            }

            $this->restaurarMaquina($bloqueado, $usuario, "Mantenimiento completado: {$bloqueado->titulo}");

            return $this->sincronizar($mantenimiento, $bloqueado);
        });

        $this->alertas->paraMaquina($resultado->maquina->refresh());

        return $resultado;
    }

    public function cancelar(MantenimientoMaquina $mantenimiento, string $motivo, User $usuario): MantenimientoMaquina
    {
        return DB::transaction(function () use ($mantenimiento, $motivo, $usuario): MantenimientoMaquina {
            $bloqueado = $this->bloquear($mantenimiento, EstadoMantenimiento::Cancelado);
            $bloqueado->estado = EstadoMantenimiento::Cancelado;
            $bloqueado->motivo_cancelacion = $motivo;
            $bloqueado->save();

            $this->restaurarMaquina($bloqueado, $usuario, "Mantenimiento cancelado: {$bloqueado->titulo}");

            return $this->sincronizar($mantenimiento, $bloqueado);
        });
    }

    public function descartarAlerta(AlertaMantenimiento $alerta, string $motivo, User $usuario): void
    {
        if ($alerta->estado !== EstadoAlertaMantenimiento::Abierta) {
            throw ValidationException::withMessages(['alerta' => 'La alerta ya no está abierta.']);
        }

        $alerta->cerrar(EstadoAlertaMantenimiento::Descartada, $usuario);

        $this->auditoria->registrar(
            accion: 'descartar_alerta',
            modulo: 'maquinaria',
            entidad: $alerta,
            descripcion: "Alerta de mantenimiento #{$alerta->id} descartada",
            motivo: $motivo,
            usuario: $usuario,
        );
    }

    private function bloquear(MantenimientoMaquina $mantenimiento, EstadoMantenimiento $destino): MantenimientoMaquina
    {
        /** @var MantenimientoMaquina $bloqueado */
        $bloqueado = MantenimientoMaquina::query()->with('maquina')->lockForUpdate()->findOrFail($mantenimiento->id);

        if (! $bloqueado->estado->puedeTransicionarA($destino)) {
            throw ValidationException::withMessages(['estado' => "Un mantenimiento «{$bloqueado->estado->etiqueta()}» no puede pasar a «{$destino->etiqueta()}»."]);
        }

        return $bloqueado;
    }

    /**
     * Devuelve la máquina al estado previo al mantenimiento si este la había cambiado y no queda otro en proceso.
     */
    private function restaurarMaquina(MantenimientoMaquina $mantenimiento, User $usuario, string $motivo): void
    {
        $anterior = $mantenimiento->estado_maquina_anterior;
        $maquina = $mantenimiento->maquina->refresh();

        if ($anterior === null || $maquina->estado === EstadoMaquina::Baja || $maquina->tieneMantenimientoEnProceso()) {
            return;
        }

        if (in_array($maquina->estado, [EstadoMaquina::EnMantenimiento, EstadoMaquina::FueraDeServicio], true) && $maquina->estado !== $anterior) {
            $this->estados->ejecutar($maquina, $anterior, $motivo, $usuario, true);
        }
    }

    private function asegurarNoBaja(Maquina $maquina): void
    {
        if ($maquina->estado === EstadoMaquina::Baja) {
            throw ValidationException::withMessages(['maquina' => 'La máquina está dada de baja.']);
        }
    }

    private function sincronizar(MantenimientoMaquina $original, MantenimientoMaquina $bloqueado): MantenimientoMaquina
    {
        $original->setRawAttributes($bloqueado->getAttributes(), true);
        $original->setRelation('maquina', $bloqueado->maquina);

        return $original;
    }
}
