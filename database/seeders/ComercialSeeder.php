<?php

namespace Database\Seeders;

use App\Models\SecuenciaFolio;
use Illuminate\Database\Seeder;

/**
 * Datos técnicos del módulo comercial: series de folios. Idempotente; no crea clientes ni datos comerciales.
 */
class ComercialSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    public const array SERIES_FOLIO = [
        'pedido' => ['Pedidos', 'PED-'],
        'venta' => ['Ventas (notas de venta)', 'VTA-'],
        'nota_credito' => ['Notas de crédito', 'NC-'],
    ];

    public function run(): void
    {
        foreach (self::SERIES_FOLIO as $clave => [$nombre, $prefijo]) {
            SecuenciaFolio::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'prefijo' => $prefijo]);
        }
    }
}
