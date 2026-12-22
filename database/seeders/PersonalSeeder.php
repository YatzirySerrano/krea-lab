<?php

namespace Database\Seeders;

use App\Models\SecuenciaFolio;
use Illuminate\Database\Seeder;

/**
 * Datos técnicos del módulo de personal: la serie de folios de número de empleado. Idempotente.
 * No crea departamentos, puestos, horarios ni tipos de incidencia: se capturan en el ERP.
 */
class PersonalSeeder extends Seeder
{
    public function run(): void
    {
        SecuenciaFolio::query()->firstOrCreate(
            ['clave' => 'empleado'],
            ['nombre' => 'Números de empleado', 'prefijo' => 'EMP-', 'longitud' => 4],
        );
    }
}
