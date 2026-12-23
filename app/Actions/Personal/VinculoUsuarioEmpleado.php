<?php

namespace App\Actions\Personal;

use App\Models\Empleado;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Vínculo entre un expediente de personal y una cuenta de usuario.
 *
 * Las reglas de conflicto de interés (nadie gestiona su propio sueldo ni aprueba su ausencia) comparan
 * `empleados.usuario_id`, que se edita con `personal.empleados.editar`. Para que no se eludan desligando la cuenta:
 *
 * - Nadie liga ni desliga su propia cuenta, en ningún expediente.
 * - Cambiar un vínculo existente (desligar o reemplazar) o ligar una cuenta que ya estuvo ligada a otro expediente
 *   exige además `seguridad.usuarios.asignar_roles` (administración de identidades, sensible).
 * - El conflicto de interés se evalúa también contra el historial (`fueVinculado`): quien estuvo ligado alguna vez al
 *   expediente sigue sin poder gestionar su sueldo ni aprobar sus ausencias.
 *
 * Todo cambio de vínculo queda en la bitácora como `vincular_usuario`.
 */
class VinculoUsuarioEmpleado
{
    public const string PERMISO_SUPERIOR = 'seguridad.usuarios.asignar_roles';

    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * @throws ValidationException
     */
    public function asegurarCambio(?Empleado $empleado, ?int $nuevoUsuarioId, User $actor): void
    {
        $anterior = $empleado?->usuario_id;

        if ($anterior === $nuevoUsuarioId) {
            return;
        }

        if ($anterior === $actor->id || $nuevoUsuarioId === $actor->id) {
            throw ValidationException::withMessages(['usuario_id' => 'No puedes ligar ni desligar tu propia cuenta de un expediente; pídeselo a otra persona.']);
        }

        $requiereSuperior = $anterior !== null
            || ($nuevoUsuarioId !== null && $this->estuvoEnOtroExpediente($nuevoUsuarioId, $empleado?->id));

        if ($requiereSuperior && ! $actor->can(self::PERMISO_SUPERIOR)) {
            throw ValidationException::withMessages(['usuario_id' => $anterior !== null
                ? 'Cambiar o retirar la cuenta ligada a un expediente requiere el permiso para asignar roles.'
                : 'Esa cuenta ya estuvo ligada a otro expediente; ligarla requiere el permiso para asignar roles.']);
        }
    }

    public function registrar(Empleado $empleado, ?int $anterior, User $actor): void
    {
        if ($anterior === $empleado->usuario_id) {
            return;
        }

        $this->auditoria->registrar(
            accion: 'vincular_usuario',
            modulo: 'personal',
            entidad: $empleado,
            valoresAnteriores: ['usuario_id' => $anterior],
            valoresNuevos: ['usuario_id' => $empleado->usuario_id],
            descripcion: "Cuenta ligada al empleado {$empleado->numero_empleado}",
            usuario: $actor,
        );
    }

    /**
     * Si la cuenta está o estuvo ligada al expediente (vínculo actual o registros de la bitácora).
     */
    public function fueVinculado(Empleado $empleado, User $usuario): bool
    {
        if ($empleado->usuario_id === $usuario->id) {
            return true;
        }

        return $this->historial($usuario->id)
            ->where('entidad_id', (string) $empleado->id)
            ->exists();
    }

    private function estuvoEnOtroExpediente(int $usuarioId, ?int $empleadoId): bool
    {
        if (Empleado::query()->where('usuario_id', $usuarioId)->when($empleadoId !== null, fn (Builder $q) => $q->whereKeyNot($empleadoId))->exists()) {
            return true;
        }

        return $this->historial($usuarioId)
            ->when($empleadoId !== null, fn (Builder $q) => $q->where('entidad_id', '!=', (string) $empleadoId))
            ->exists();
    }

    /**
     * Registros de la bitácora de expedientes donde la cuenta aparece como `usuario_id` (antes o después del cambio).
     *
     * @return Builder<RegistroAuditoria>
     */
    private function historial(int $usuarioId): Builder
    {
        return RegistroAuditoria::query()
            ->where('entidad_tipo', (new Empleado)->getMorphClass())
            ->where(function (Builder $q) use ($usuarioId): void {
                foreach (['valores_anteriores->usuario_id', 'valores_nuevos->usuario_id'] as $ruta) {
                    $q->orWhere($ruta, $usuarioId)->orWhere($ruta, (string) $usuarioId);
                }
            });
    }
}
