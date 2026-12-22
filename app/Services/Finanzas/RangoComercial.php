<?php

namespace App\Services\Finanzas;

use App\Support\Formato;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Rango de días comerciales (zona `krea.zona_horaria_comercial`) expresado en UTC: [desde, hasta).
 *
 * Un cobro a las 23:30 de Ciudad de México cae en ese día comercial aunque en UTC ya sea el día siguiente.
 */
final readonly class RangoComercial
{
    public function __construct(
        public CarbonImmutable $desde,
        public CarbonImmutable $hasta,
    ) {}

    /**
     * @param  string  $desde  Día comercial inicial `Y-m-d` (inclusive).
     * @param  string  $hasta  Día comercial final `Y-m-d` (inclusive).
     */
    public static function dias(string $desde, string $hasta): self
    {
        $zona = Formato::zonaHoraria();

        return new self(
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$desde} 00:00:00", $zona)->utc(),
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$hasta} 00:00:00", $zona)->addDay()->utc(),
        );
    }

    public static function mes(int $anio, int $mes): self
    {
        $inicio = CarbonImmutable::create($anio, $mes, 1, 0, 0, 0, Formato::zonaHoraria());

        return new self($inicio->utc(), $inicio->addMonth()->utc());
    }

    /**
     * Mes comercial que contiene el instante dado.
     */
    public static function mesDe(CarbonInterface $instante): self
    {
        $local = CarbonImmutable::instance($instante)->setTimezone(Formato::zonaHoraria());

        return self::mes($local->year, $local->month);
    }

    /**
     * Día comercial (`Y-m-d`) de un instante UTC.
     */
    public static function diaComercial(CarbonInterface $instante): string
    {
        return CarbonImmutable::instance($instante)->setTimezone(Formato::zonaHoraria())->toDateString();
    }

    /**
     * Instante UTC para un hecho capturado por día comercial: ahora si es hoy; si no, las 12:00 de ese día en la
     * zona comercial (lejos de los límites del día).
     */
    public static function instanteDe(string $dia): CarbonImmutable
    {
        if ($dia === self::diaComercial(CarbonImmutable::now())) {
            return CarbonImmutable::now();
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$dia} 12:00:00", Formato::zonaHoraria())->utc();
    }

    public function contiene(CarbonInterface $instante): bool
    {
        return $instante->greaterThanOrEqualTo($this->desde) && $instante->lessThan($this->hasta);
    }

    /**
     * @return array{desde: string, hasta: string}
     */
    public function diasComerciales(): array
    {
        return [
            'desde' => self::diaComercial($this->desde),
            'hasta' => self::diaComercial($this->hasta->subSecond()),
        ];
    }
}
