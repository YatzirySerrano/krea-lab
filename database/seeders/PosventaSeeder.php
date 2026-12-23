<?php

namespace Database\Seeders;

use App\Models\SecuenciaFolio;
use Illuminate\Database\Seeder;

/**
 * Datos técnicos de posventa y cotizaciones: series de folios. Idempotente; no crea políticas ni plazos (se
 * configuran en el ERP).
 */
class PosventaSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    public const array SERIES_FOLIO = [
        'devolucion' => ['Devoluciones', 'DEV-'],
        'reclamacion_garantia' => ['Reclamaciones de garantía', 'GAR-'],
        'cotizacion' => ['Cotizaciones a clientes', 'COT-'],
    ];

    public function run(): void
    {
        foreach (self::SERIES_FOLIO as $clave => [$nombre, $prefijo]) {
            SecuenciaFolio::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'prefijo' => $prefijo]);
        }
    }
}
