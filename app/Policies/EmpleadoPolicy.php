<?php

namespace App\Policies;

use App\Actions\Personal\VinculoUsuarioEmpleado;
use App\Models\Empleado;
use App\Models\User;

/**
 * Autorización sobre empleados y sus recursos dependientes (expediente, contratos, sueldos, incidencias…).
 *
 * Nadie gestiona su propio sueldo: evita conflicto de interés aunque tenga el permiso. Se compara contra el vínculo
 * actual y el historial (`VinculoUsuarioEmpleado::fueVinculado`) para que desligar la cuenta no lo eluda.
 */
class EmpleadoPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('personal.empleados.consultar');
    }

    public function view(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.empleados.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('personal.empleados.crear');
    }

    public function update(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.empleados.editar');
    }

    public function darBaja(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.empleados.dar_baja') && $empleado->estaActivo();
    }

    public function reactivar(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.empleados.dar_baja') && ! $empleado->estaActivo();
    }

    public function verDatosSensibles(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.datos_sensibles.consultar');
    }

    public function verCompensaciones(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.compensaciones.consultar');
    }

    public function gestionarCompensaciones(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.compensaciones.gestionar')
            && $empleado->estaActivo()
            && ! app(VinculoUsuarioEmpleado::class)->fueVinculado($empleado, $actor);
    }

    public function verDocumentos(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.documentos.consultar');
    }

    public function gestionarDocumentos(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.documentos.gestionar');
    }

    public function gestionarContratos(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.empleados.editar');
    }

    public function gestionarIncidencias(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.incidencias.gestionar');
    }

    public function gestionarActividades(User $actor, Empleado $empleado): bool
    {
        return $actor->can('personal.actividades.gestionar');
    }
}
