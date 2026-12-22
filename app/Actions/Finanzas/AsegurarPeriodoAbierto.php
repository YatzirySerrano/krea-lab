<?php

namespace App\Actions\Finanzas;

use App\Enums\EstadoPeriodoFinanciero;
use App\Models\PeriodoFinanciero;
use App\Services\Finanzas\RangoComercial;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Única validación de periodo (FINANCIAL_RULES §10): toda operación financiera o de inventario la llama con su
 * fecha contable. Resuelve (y crea, abierto, si no existe) el mes comercial que contiene la fecha y rechaza la
 * operación si está cerrado. Dentro de una transacción bloquea la fila en modo compartido para que un cierre
 * concurrente espere a que la operación termine.
 */
class AsegurarPeriodoAbierto
{
    /**
     * @throws ValidationException
     */
    public function ejecutar(CarbonInterface $fecha, string $campo = 'fecha'): PeriodoFinanciero
    {
        $periodo = $this->resolver($fecha);

        if (DB::transactionLevel() > 0) {
            $periodo = PeriodoFinanciero::query()->whereKey($periodo->id)->sharedLock()->firstOrFail();
        }

        if ($periodo->estado === EstadoPeriodoFinanciero::Cerrado) {
            $nombre = sprintf('%02d/%d', $periodo->mes, $periodo->anio);

            throw ValidationException::withMessages([
                $campo => "El periodo {$nombre} está cerrado: no se pueden registrar ni cancelar operaciones con esa fecha.",
            ]);
        }

        return $periodo;
    }

    /**
     * Periodo del mes comercial que contiene la fecha, sin validar su estado.
     */
    public function resolver(CarbonInterface $fecha): PeriodoFinanciero
    {
        $rango = RangoComercial::mesDe($fecha);
        $local = CarbonImmutable::instance($rango->desde)->setTimezone(Formato::zonaHoraria());
        $claves = ['anio' => $local->year, 'mes' => $local->month];

        $existente = PeriodoFinanciero::query()->where($claves)->first();

        if ($existente !== null) {
            return $existente;
        }

        try {
            return PeriodoFinanciero::query()->forceCreate([
                ...$claves,
                'inicia_en' => $rango->desde,
                'termina_en' => $rango->hasta,
                'estado' => EstadoPeriodoFinanciero::Abierto,
            ]);
        } catch (UniqueConstraintViolationException) {
            return PeriodoFinanciero::query()->where($claves)->firstOrFail();
        }
    }
}
