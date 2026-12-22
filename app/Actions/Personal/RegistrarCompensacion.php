<?php

namespace App\Actions\Personal;

use App\Enums\PeriodicidadPago;
use App\Models\CompensacionEmpleado;
use App\Models\Empleado;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un cambio de sueldo base: crea un registro nuevo y cierra la vigencia del anterior (un día antes).
 * Los registros existentes nunca se editan ni se eliminan. No calcula impuestos ni cuotas: no es nómina.
 */
class RegistrarCompensacion
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function ejecutar(Empleado $empleado, int $sueldoBaseCentavos, PeriodicidadPago $periodicidad, string $vigenteDesde, ?string $motivo, User $actor): CompensacionEmpleado
    {
        $desde = CarbonImmutable::parse($vigenteDesde)->startOfDay();

        return DB::transaction(function () use ($empleado, $sueldoBaseCentavos, $periodicidad, $desde, $motivo, $actor): CompensacionEmpleado {
            Empleado::query()->whereKey($empleado->id)->lockForUpdate()->first();

            $vigente = $empleado->compensaciones()->whereNull('vigente_hasta')->latest('vigente_desde')->first();

            if ($vigente !== null && $desde->lte($vigente->vigente_desde)) {
                throw ValidationException::withMessages(['vigente_desde' => 'La nueva vigencia debe iniciar después del '.$vigente->vigente_desde->format('d/m/Y').' (inicio del sueldo vigente).']);
            }

            if ($empleado->compensaciones()->where('vigente_desde', '>=', $desde->toDateString())->exists()) {
                throw ValidationException::withMessages(['vigente_desde' => 'Ya existe un sueldo registrado a partir de esa fecha.']);
            }

            $vigente?->update(['vigente_hasta' => $desde->subDay()->toDateString()]);

            $compensacion = CompensacionEmpleado::query()->create([
                'empleado_id' => $empleado->id,
                'sueldo_base_centavos' => $sueldoBaseCentavos,
                'periodicidad' => $periodicidad,
                'vigente_desde' => $desde->toDateString(),
                'motivo' => $motivo,
                'registrada_por' => $actor->id,
            ]);

            $this->auditoria->registrar(
                accion: 'cambiar_sueldo',
                modulo: 'personal',
                entidad: $empleado,
                valoresAnteriores: $vigente === null ? [] : ['sueldo_base_centavos' => RegistradorAuditoria::VALOR_OCULTO, 'periodicidad' => $vigente->periodicidad->value],
                valoresNuevos: ['sueldo_base_centavos' => RegistradorAuditoria::VALOR_OCULTO, 'periodicidad' => $periodicidad->value, 'vigente_desde' => $desde->toDateString()],
                descripcion: "Cambio de sueldo del empleado {$empleado->numero_empleado}",
                motivo: $motivo,
                contexto: ['compensacion_id' => $compensacion->id],
            );

            return $compensacion;
        });
    }
}
