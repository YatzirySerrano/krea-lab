<?php

namespace Database\Seeders;

use App\Enums\MagnitudUnidad;
use App\Models\SecuenciaFolio;
use App\Models\UnidadMedida;
use Illuminate\Database\Seeder;

/**
 * Catálogos técnicos (no comerciales): unidades del SI y series de folios iniciales. Idempotente y seguro en producción.
 * No crea impuestos, precios, almacenes ni datos del negocio: esos se capturan en el ERP.
 */
class CatalogosTecnicosSeeder extends Seeder
{
    public function run(): void
    {
        $unidades = [
            ['Gramo', 'g', MagnitudUnidad::Masa, '1', 2],
            ['Kilogramo', 'kg', MagnitudUnidad::Masa, '1000', 3],
            ['Milímetro', 'mm', MagnitudUnidad::Longitud, '1', 1],
            ['Centímetro', 'cm', MagnitudUnidad::Longitud, '10', 2],
            ['Metro', 'm', MagnitudUnidad::Longitud, '1000', 3],
            ['Centímetro cuadrado', 'cm2', MagnitudUnidad::Superficie, '1', 2],
            ['Metro cuadrado', 'm2', MagnitudUnidad::Superficie, '10000', 4],
            ['Mililitro', 'ml', MagnitudUnidad::Volumen, '1', 1],
            ['Litro', 'l', MagnitudUnidad::Volumen, '1000', 3],
            ['Pieza', 'pza', MagnitudUnidad::Unidad, '1', 0],
            ['Minuto', 'min', MagnitudUnidad::Tiempo, '1', 0],
            ['Hora', 'h', MagnitudUnidad::Tiempo, '60', 2],
        ];

        foreach ($unidades as [$nombre, $clave, $magnitud, $factor, $decimales]) {
            UnidadMedida::query()->firstOrCreate(
                ['clave' => $clave],
                ['nombre' => $nombre, 'magnitud' => $magnitud, 'factor_base' => $factor, 'decimales' => $decimales],
            );
        }

        $series = [
            ['orden_compra', 'Órdenes de compra', 'OC-'],
            ['recepcion_compra', 'Recepciones de compra', 'RC-'],
            ['solicitud_compra', 'Solicitudes de compra', 'SC-'],
            ['cotizacion_proveedor', 'Cotizaciones de proveedor', 'CP-'],
            ['conteo_fisico', 'Conteos físicos de inventario', 'CF-'],
        ];

        foreach ($series as [$clave, $nombre, $prefijo]) {
            SecuenciaFolio::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'prefijo' => $prefijo]);
        }
    }
}
