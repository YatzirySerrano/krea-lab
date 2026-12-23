<?php

namespace Database\Seeders;

use App\Enums\SeccionFlujo;
use App\Enums\TipoResultado;
use App\Models\CategoriaFinanciera;
use App\Models\SecuenciaFolio;
use Illuminate\Database\Seeder;

/**
 * Datos técnicos del punto de venta: categorías de sistema para diferencias de caja y serie de folios de sesiones.
 * Idempotente y seguro en producción. No crea cajas, cuentas, promociones ni datos del negocio.
 *
 * - `faltantes_caja`: gasto operativo (operación). Un faltante es efectivo que salió sin respaldo: reduce la
 *   utilidad operativa y el flujo de operación por el mismo importe.
 * - `sobrantes_caja`: neutra y sin sección de flujo. Un sobrante no es venta (el ingreso solo se reconoce con
 *   `ventas`, FINANCIAL_RULES §1/§3): entra a la cuenta de la caja sin efecto en resultados hasta que finanzas lo
 *   aclare o lo reclasifique.
 */
class PuntoVentaSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: TipoResultado, 2: SeccionFlujo}>
     */
    public const array CATEGORIAS_SISTEMA = [
        'faltantes_caja' => ['Faltantes de caja', TipoResultado::GastoOperativo, SeccionFlujo::Operacion],
        'sobrantes_caja' => ['Sobrantes de caja por aclarar', TipoResultado::Neutro, SeccionFlujo::Ninguna],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIAS_SISTEMA as $clave => [$nombre, $tipo, $seccion]) {
            CategoriaFinanciera::query()->firstOrCreate(
                ['clave' => $clave],
                ['nombre' => $nombre, 'tipo_resultado' => $tipo, 'seccion_flujo' => $seccion, 'activa' => true],
            )->forceFill(['es_sistema' => true])->saveQuietly();
        }

        SecuenciaFolio::query()->firstOrCreate(['clave' => 'sesion_caja'], ['nombre' => 'Sesiones de caja', 'prefijo' => 'SCJ-']);
    }
}
