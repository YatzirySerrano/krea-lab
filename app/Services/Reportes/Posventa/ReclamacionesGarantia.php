<?php

namespace App\Services\Reportes\Posventa;

use App\Enums\EstadoReclamacionGarantia;
use App\Enums\ResolucionGarantia;
use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reclamaciones de garantía del periodo por estado y resolución. El costo de atenderlas (reparación o reposición) es
 * un costo interno: solo con `comercial.costos.consultar`.
 */
class ReclamacionesGarantia extends Reporte
{
    public function clave(): string
    {
        return 'posventa-garantias';
    }

    public function titulo(): string
    {
        return 'Reclamaciones de garantía';
    }

    public function descripcion(): string
    {
        return 'Reclamaciones del periodo por estado y forma de resolución.';
    }

    public function grupo(): string
    {
        return 'Posventa';
    }

    public function permisos(): array
    {
        return ['reportes.posventa.consultar'];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('estado', 'Estado', 18),
            Columna::texto('resolucion', 'Resolución', 18),
            Columna::entero('reclamaciones', 'Reclamaciones', true),
            Columna::cantidad('cantidad', 'Piezas', true),
            Columna::centavos('costo_centavos', 'Costo de atención')->requiere('comercial.costos.consultar'),
        ];
    }

    public function notas(): array
    {
        return ['Por fecha de la reclamación. El costo es el registrado al resolver (reparación o reposición).'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return DB::table('reclamaciones_garantia')
            ->where('created_at', '>=', $rango->desde)->where('created_at', '<', $rango->hasta)
            ->groupBy('estado', 'resolucion')
            ->selectRaw('estado AS estado_clave, resolucion AS resolucion_clave, COUNT(*) AS reclamaciones, COALESCE(SUM(cantidad), 0) AS cantidad, '
                .'COALESCE(SUM(costo_centavos), 0) AS costo_centavos')
            ->orderBy('estado')->orderBy('resolucion');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('estado_clave', $fila)) {
            $fila['estado'] = EstadoReclamacionGarantia::tryFrom((string) $fila['estado_clave'])?->etiqueta();
            $fila['resolucion'] = $fila['resolucion_clave'] === null ? 'Sin resolver' : ResolucionGarantia::tryFrom((string) $fila['resolucion_clave'])?->etiqueta();
        }

        return $fila;
    }
}
