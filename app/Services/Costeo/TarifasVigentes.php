<?php

namespace App\Services\Costeo;

use App\Enums\ClaveTarifaCosteo;
use App\Models\TarifaCosteo;
use Carbon\CarbonInterface;

/**
 * Tarifas de costeo vigentes en un instante. Si hubiera dos vigencias traslapadas gana la de inicio más reciente.
 */
final class TarifasVigentes
{
    /**
     * @param  array<string, TarifaCosteo>  $tarifas
     */
    private function __construct(private readonly array $tarifas) {}

    public static function en(CarbonInterface $fecha): self
    {
        $tarifas = [];

        foreach (TarifaCosteo::query()->vigentesEn($fecha)->orderBy('vigente_desde')->orderBy('id')->get() as $tarifa) {
            $tarifas[$tarifa->clave->value] = $tarifa;
        }

        return new self($tarifas);
    }

    public function tarifa(ClaveTarifaCosteo $clave): ?TarifaCosteo
    {
        return $this->tarifas[$clave->value] ?? null;
    }

    public function valor(ClaveTarifaCosteo $clave): ?string
    {
        return $this->tarifa($clave)?->valor;
    }

    /**
     * @return array<string, array{id: int, valor: string, vigente_desde: string}>
     */
    public function instantanea(): array
    {
        return array_map(fn (TarifaCosteo $tarifa): array => [
            'id' => $tarifa->id,
            'valor' => $tarifa->valor,
            'vigente_desde' => $tarifa->vigente_desde->toIso8601String(),
        ], $this->tarifas);
    }
}
