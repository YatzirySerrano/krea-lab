<?php

namespace Database\Seeders;

use App\Models\SecuenciaFolio;
use Illuminate\Database\Seeder;

/**
 * Datos técnicos de producción: serie de folios de órdenes de producción. Idempotente; no crea datos comerciales.
 */
class ProduccionSeeder extends Seeder
{
    public function run(): void
    {
        SecuenciaFolio::query()->firstOrCreate(['clave' => 'orden_produccion'], ['nombre' => 'Órdenes de producción', 'prefijo' => 'OP-']);
    }
}
