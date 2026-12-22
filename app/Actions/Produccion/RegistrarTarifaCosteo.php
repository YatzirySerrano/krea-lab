<?php

namespace App\Actions\Produccion;

use App\Enums\ClaveTarifaCosteo;
use App\Models\TarifaCosteo;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra una vigencia nueva de una tarifa de costeo. No hay edición ni borrado: la tarifa anterior conserva su
 * valor y solo se le cierra `vigente_hasta`. No se aceptan vigencias retroactivas (los costos ya calculados no cambian).
 */
class RegistrarTarifaCosteo
{
    public function ejecutar(ClaveTarifaCosteo $clave, string $valor, ?CarbonInterface $vigenteDesde, ?string $notas, User $usuario): TarifaCosteo
    {
        $valor = Decimal::normalizar($valor, Decimal::ESCALA_COSTO);
        $vigenteDesde ??= now();

        if ($vigenteDesde->lessThan(now()->subMinute())) {
            throw ValidationException::withMessages(['vigente_desde' => 'La vigencia no puede iniciar en el pasado.']);
        }

        if (Decimal::comparar($valor, '0') < 0) {
            throw ValidationException::withMessages(['valor' => 'El valor no puede ser negativo.']);
        }

        if ($clave === ClaveTarifaCosteo::MultiploRedondeoPrecio && (Decimal::comparar($valor, '1') < 0 || ! preg_match('/^\d+\.0+$/', $valor))) {
            throw ValidationException::withMessages(['valor' => 'El múltiplo de redondeo es un número entero de centavos (1 o más).']);
        }

        if ($clave->esPorcentaje() && Decimal::comparar($valor, '1000') > 0) {
            throw ValidationException::withMessages(['valor' => 'El porcentaje no puede exceder 1000 %.']);
        }

        return DB::transaction(function () use ($clave, $valor, $vigenteDesde, $notas, $usuario): TarifaCosteo {
            $ultima = TarifaCosteo::query()
                ->where('clave', $clave->value)
                ->orderByDesc('vigente_desde')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($ultima !== null && $vigenteDesde->lessThanOrEqualTo($ultima->vigente_desde)) {
                throw ValidationException::withMessages(['vigente_desde' => 'La nueva vigencia debe iniciar después de la vigencia más reciente ('.$ultima->vigente_desde->toDateTimeString().' UTC).']);
            }

            $ultima?->forceFill(['vigente_hasta' => $vigenteDesde])->save();

            return TarifaCosteo::query()->create([
                'clave' => $clave,
                'valor' => $valor,
                'vigente_desde' => $vigenteDesde,
                'notas' => $notas,
                'creado_por' => $usuario->id,
            ]);
        });
    }
}
