<?php

namespace App\Actions\Catalogo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Genera slugs y SKU únicos. Consulta la tabla directamente para incluir registros eliminados lógicamente,
 * porque los índices únicos también los cubren.
 */
class GenerarIdentificadores
{
    /**
     * @param  array<string, int|string>  $alcance  Columnas que delimitan la unicidad (p. ej. `atributo_id`).
     */
    public function slug(string $tabla, string $texto, ?int $ignorarId = null, int $longitudMaxima = 140, array $alcance = []): string
    {
        $base = Str::limit(Str::slug($texto), $longitudMaxima - 6, '');
        $base = trim($base, '-') !== '' ? trim($base, '-') : 'elemento';

        return $this->primeroDisponible($base, '-', fn (string $candidato): bool => DB::table($tabla)
            ->where('slug', $candidato)
            ->when($ignorarId !== null, fn ($consulta) => $consulta->where('id', '!=', $ignorarId))
            ->where($alcance)
            ->exists());
    }

    public function sku(string $texto, ?int $ignorarId = null): string
    {
        $base = Str::upper(Str::limit(Str::slug($texto), 50, ''));
        $base = trim($base, '-') !== '' ? trim($base, '-') : 'SKU';

        return $this->primeroDisponible($base, '-', fn (string $candidato): bool => DB::table('variantes_producto')
            ->where('sku', $candidato)
            ->when($ignorarId !== null, fn ($consulta) => $consulta->where('id', '!=', $ignorarId))
            ->exists());
    }

    /**
     * @param  callable(string): bool  $ocupado
     */
    private function primeroDisponible(string $base, string $separador, callable $ocupado): string
    {
        $candidato = $base;
        $sufijo = 2;

        while ($ocupado($candidato)) {
            $candidato = $base.$separador.$sufijo;
            $sufijo++;
        }

        return $candidato;
    }
}
