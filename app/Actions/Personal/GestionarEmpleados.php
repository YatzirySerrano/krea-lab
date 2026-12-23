<?php

namespace App\Actions\Personal;

use App\Actions\Seguridad\GestionarUsuarios;
use App\Enums\EstadoEmpleado;
use App\Models\Empleado;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición, baja y reactivación de empleados.
 *
 * - El número de empleado se toma del formulario o, si viene vacío, de la serie de folios `empleado`.
 * - La baja conserva el registro y su historial; cierra la vigencia del sueldo. No borra la cuenta ligada:
 *   solo la desactiva si se pide explícitamente y el actor puede desactivar usuarios.
 */
class GestionarEmpleados
{
    public const string SERIE_FOLIO = 'empleado';

    public function __construct(
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
        private readonly GestionarUsuarios $usuarios,
        private readonly VinculoUsuarioEmpleado $vinculo,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  Validados por `GuardarEmpleadoRequest`.
     */
    public function crear(array $datos, User $actor): Empleado
    {
        $this->vinculo->asegurarCambio(null, self::usuarioIdDe($datos), $actor);

        return DB::transaction(function () use ($datos, $actor): Empleado {
            $numero = $datos['numero_empleado'] ?? null;

            $empleado = new Empleado;
            $empleado->fill([...$datos, 'numero_empleado' => is_string($numero) && $numero !== '' ? $numero : $this->siguienteNumeroLibre()]);
            $empleado->creado_por = $actor->id;
            $empleado->save();
            $this->vinculo->registrar($empleado, null, $actor);

            return $empleado;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(Empleado $empleado, array $datos, User $actor): Empleado
    {
        if (array_key_exists('usuario_id', $datos)) {
            $datos['usuario_id'] = self::usuarioIdDe($datos);
            $this->vinculo->asegurarCambio($empleado, $datos['usuario_id'], $actor);
        }

        if (array_key_exists('jefe_id', $datos) && $datos['jefe_id'] !== null) {
            $this->validarJefe($empleado, (int) $datos['jefe_id']);
        }

        if (array_key_exists('numero_empleado', $datos) && ($datos['numero_empleado'] === null || $datos['numero_empleado'] === '')) {
            unset($datos['numero_empleado']);
        }

        $anterior = $empleado->usuario_id;

        DB::transaction(function () use ($empleado, $datos, $anterior, $actor): void {
            $empleado->update($datos);
            $this->vinculo->registrar($empleado, $anterior, $actor);
        });

        return $empleado;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private static function usuarioIdDe(array $datos): ?int
    {
        $valor = $datos['usuario_id'] ?? null;

        return is_numeric($valor) ? (int) $valor : null;
    }

    public function darBaja(Empleado $empleado, string $fechaBaja, string $motivo, User $actor, bool $desactivarUsuario = false): void
    {
        if (! $empleado->estaActivo()) {
            throw ValidationException::withMessages(['fecha_baja' => 'El empleado ya está dado de baja.']);
        }

        $fecha = CarbonImmutable::parse($fechaBaja)->startOfDay();

        if ($fecha->lt($empleado->fecha_ingreso)) {
            throw ValidationException::withMessages(['fecha_baja' => 'La fecha de baja no puede ser anterior a la fecha de ingreso.']);
        }

        $usuario = $empleado->usuario;

        if ($desactivarUsuario && $usuario !== null && ! $actor->can('cambiarEstado', $usuario)) {
            throw ValidationException::withMessages(['desactivar_usuario' => 'No tienes permiso para desactivar la cuenta de este usuario.']);
        }

        DB::transaction(function () use ($empleado, $fecha, $motivo, $actor, $desactivarUsuario, $usuario): void {
            $empleado->forceFill([
                'estado' => EstadoEmpleado::Baja,
                'fecha_baja' => $fecha->toDateString(),
                'motivo_baja' => $motivo,
            ])->saveQuietly();

            $empleado->compensaciones()->whereNull('vigente_hasta')->get()->each(function ($compensacion) use ($fecha): void {
                $compensacion->update(['vigente_hasta' => $fecha->max($compensacion->vigente_desde)->toDateString()]);
            });

            $this->auditoria->registrar(
                accion: 'dar_baja',
                modulo: 'personal',
                entidad: $empleado,
                valoresAnteriores: ['estado' => EstadoEmpleado::Activo->value],
                valoresNuevos: ['estado' => EstadoEmpleado::Baja->value, 'fecha_baja' => $fecha->toDateString()],
                descripcion: "Baja del empleado {$empleado->numero_empleado}",
                motivo: $motivo,
                contexto: ['usuario_id' => $usuario?->id, 'usuario_desactivado' => $desactivarUsuario && $usuario !== null],
            );

            if ($desactivarUsuario && $usuario !== null) {
                $this->usuarios->cambiarEstado($usuario, false, $actor, "Baja del empleado {$empleado->numero_empleado}: {$motivo}");
            }
        });
    }

    public function reactivar(Empleado $empleado, ?string $motivo): void
    {
        if ($empleado->estaActivo()) {
            return;
        }

        DB::transaction(function () use ($empleado, $motivo): void {
            $anteriores = ['estado' => $empleado->estado->value, 'fecha_baja' => $empleado->fecha_baja?->toDateString(), 'motivo_baja' => $empleado->motivo_baja];

            $empleado->forceFill(['estado' => EstadoEmpleado::Activo, 'fecha_baja' => null, 'motivo_baja' => null])->saveQuietly();

            $this->auditoria->registrar(
                accion: 'reactivar',
                modulo: 'personal',
                entidad: $empleado,
                valoresAnteriores: $anteriores,
                valoresNuevos: ['estado' => EstadoEmpleado::Activo->value],
                descripcion: "Reactivación del empleado {$empleado->numero_empleado}",
                motivo: $motivo,
            );
        });
    }

    /**
     * Siguiente folio de la serie que no esté ocupado por un número capturado manualmente.
     */
    private function siguienteNumeroLibre(): string
    {
        do {
            $numero = $this->folios->siguiente(self::SERIE_FOLIO);
        } while (Empleado::query()->where('numero_empleado', $numero)->exists());

        return $numero;
    }

    /**
     * El responsable no puede ser el propio empleado ni alguien que dependa de él (evita ciclos).
     */
    private function validarJefe(Empleado $empleado, int $jefeId): void
    {
        $visitados = [];
        $actual = $jefeId;

        while ($actual !== null) {
            if ($actual === $empleado->id) {
                throw ValidationException::withMessages(['jefe_id' => 'El responsable no puede ser el propio empleado ni alguien a su cargo.']);
            }

            if (isset($visitados[$actual])) {
                return;
            }

            $visitados[$actual] = true;
            $siguiente = Empleado::query()->whereKey($actual)->value('jefe_id');
            $actual = is_numeric($siguiente) ? (int) $siguiente : null;
        }
    }
}
