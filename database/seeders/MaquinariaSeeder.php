<?php

namespace Database\Seeders;

use App\Models\TipoMaquina;
use Illuminate\Database\Seeder;

/**
 * Tipos técnicos genéricos de máquina (los mismos de PRODUCTION.md §2). No son datos comerciales:
 * no incluyen marcas, modelos, costos ni máquinas. Idempotente; el propietario puede renombrarlos o desactivarlos.
 */
class MaquinariaSeeder extends Seeder
{
    public function run(): void
    {
        $tipos = [
            ['impresora_fdm', 'Impresora 3D FDM', 'Impresión por deposición de filamento.'],
            ['impresora_resina', 'Impresora 3D de resina', 'Impresión por fotocurado de resina.'],
            ['laser_co2', 'Grabadora/cortadora láser CO₂', 'Grabado y corte de madera, MDF, acrílico y similares.'],
            ['laser_fibra', 'Grabadora láser de fibra', 'Marcado de metales y plásticos.'],
            ['auxiliar', 'Equipo auxiliar', 'Equipo de apoyo (curado, lavado, secado, extracción…).'],
            ['herramienta', 'Herramienta', 'Herramientas manuales o eléctricas de acabado y ensamble.'],
        ];

        foreach ($tipos as [$clave, $nombre, $descripcion]) {
            TipoMaquina::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'descripcion' => $descripcion]);
        }
    }
}
