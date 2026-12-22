<?php

namespace App\Actions\Personal;

use App\Enums\OrigenAsistencia;
use App\Models\Empleado;
use App\Models\RegistroAsistencia;
use App\Models\User;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Captura manual de asistencia. Las horas llegan en hora local comercial (`Y-m-d\TH:i`) y se guardan en UTC;
 * `fecha` es el día comercial de la entrada.
 *
 * Reglas: la salida es posterior a la entrada y dentro de 24 h; un empleado no tiene dos registros abiertos
 * ni registros que se traslapen; no se registran horas futuras.
 */
class RegistrarAsistencia
{
    public const int HORAS_MAXIMAS_JORNADA = 24;

    public function registrar(Empleado $empleado, string $entradaLocal, ?string $salidaLocal, ?string $notas, User $actor): RegistroAsistencia
    {
        if (! $empleado->estaActivo()) {
            throw ValidationException::withMessages(['empleado_id' => 'El empleado está dado de baja.']);
        }

        [$entrada, $salida] = $this->interpretar($entradaLocal, $salidaLocal);

        return DB::transaction(function () use ($empleado, $entrada, $salida, $notas, $actor): RegistroAsistencia {
            Empleado::query()->whereKey($empleado->id)->lockForUpdate()->first();

            $this->validarSinConflictos($empleado->id, $entrada, $salida, null);

            return RegistroAsistencia::query()->create([
                'empleado_id' => $empleado->id,
                'fecha' => $entrada->setTimezone(Formato::zonaHoraria())->toDateString(),
                'entrada_en' => $entrada,
                'salida_en' => $salida,
                'origen' => OrigenAsistencia::Manual,
                'notas' => $notas,
                'registrado_por' => $actor->id,
            ]);
        });
    }

    public function registrarSalida(RegistroAsistencia $registro, string $salidaLocal): void
    {
        if ($registro->salida_en !== null) {
            throw ValidationException::withMessages(['salida' => 'El registro ya tiene salida; usa la corrección.']);
        }

        [$entrada, $salida] = $this->interpretar(
            $registro->entrada_en->setTimezone(Formato::zonaHoraria())->format('Y-m-d\TH:i'),
            $salidaLocal,
        );

        DB::transaction(function () use ($registro, $entrada, $salida): void {
            $this->validarSinConflictos($registro->empleado_id, $entrada, $salida, $registro->id);
            $registro->update(['salida_en' => $salida]);
        });
    }

    /**
     * Corrige entrada y salida de un registro; queda marcado como corrección y el cambio se audita con su motivo.
     */
    public function corregir(RegistroAsistencia $registro, string $entradaLocal, ?string $salidaLocal, string $motivo): void
    {
        [$entrada, $salida] = $this->interpretar($entradaLocal, $salidaLocal);

        DB::transaction(function () use ($registro, $entrada, $salida, $motivo): void {
            Empleado::query()->whereKey($registro->empleado_id)->lockForUpdate()->first();
            $this->validarSinConflictos($registro->empleado_id, $entrada, $salida, $registro->id);

            $registro->update([
                'fecha' => $entrada->setTimezone(Formato::zonaHoraria())->toDateString(),
                'entrada_en' => $entrada,
                'salida_en' => $salida,
                'origen' => OrigenAsistencia::Correccion,
                'notas' => $motivo,
            ]);
        });
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function interpretar(string $entradaLocal, ?string $salidaLocal): array
    {
        $zona = Formato::zonaHoraria();
        $entrada = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $entradaLocal, $zona);
        $salida = $salidaLocal !== null && $salidaLocal !== '' ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $salidaLocal, $zona) : null;

        if (! $entrada instanceof CarbonImmutable) {
            throw ValidationException::withMessages(['entrada' => 'La hora de entrada no es válida.']);
        }

        if ($salidaLocal !== null && $salidaLocal !== '' && ! $salida instanceof CarbonImmutable) {
            throw ValidationException::withMessages(['salida' => 'La hora de salida no es válida.']);
        }

        $entrada = $entrada->utc();
        $salida = $salida?->utc();
        $ahora = CarbonImmutable::now()->addMinute();

        if ($entrada->gt($ahora) || ($salida !== null && $salida->gt($ahora))) {
            throw ValidationException::withMessages(['entrada' => 'No se registran horas futuras.']);
        }

        if ($salida !== null && $salida->lte($entrada)) {
            throw ValidationException::withMessages(['salida' => 'La salida debe ser posterior a la entrada.']);
        }

        if ($salida !== null && $entrada->diffInHours($salida) > self::HORAS_MAXIMAS_JORNADA) {
            throw ValidationException::withMessages(['salida' => 'Un registro no puede abarcar más de '.self::HORAS_MAXIMAS_JORNADA.' horas.']);
        }

        return [$entrada, $salida];
    }

    private function validarSinConflictos(int $empleadoId, CarbonImmutable $entrada, ?CarbonImmutable $salida, ?int $excluirId): void
    {
        $otros = RegistroAsistencia::query()
            ->where('empleado_id', $empleadoId)
            ->when($excluirId !== null, fn ($q) => $q->whereKeyNot($excluirId));

        if ($salida === null && (clone $otros)->whereNull('salida_en')->exists()) {
            throw ValidationException::withMessages(['entrada' => 'El empleado ya tiene una entrada sin salida. Registra primero su salida.']);
        }

        $finNuevo = $salida ?? CarbonImmutable::now();

        $traslape = (clone $otros)
            ->where('entrada_en', '<', $finNuevo)
            ->where(fn ($q) => $q->whereNull('salida_en')->orWhere('salida_en', '>', $entrada))
            ->exists();

        if ($traslape) {
            throw ValidationException::withMessages(['entrada' => 'El horario se traslapa con otro registro de asistencia del empleado.']);
        }
    }
}
