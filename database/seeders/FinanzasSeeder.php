<?php

namespace Database\Seeders;

use App\Enums\SeccionFlujo;
use App\Enums\TipoResultado;
use App\Models\CategoriaFinanciera;
use App\Models\SecuenciaFolio;
use Illuminate\Database\Seeder;

/**
 * Datos técnicos mínimos de finanzas: categorías de SISTEMA que usan las Actions y series de folios.
 * Idempotente y seguro en producción. No crea cuentas, montos, presupuestos ni datos del negocio.
 */
class FinanzasSeeder extends Seeder
{
    /**
     * Claves que el código usa explícitamente (`CategoriaFinanciera::sistema()`).
     *
     * @var array<string, array{0: string, 1: TipoResultado, 2: SeccionFlujo}>
     */
    public const array CATEGORIAS_SISTEMA = [
        'ventas_productos' => ['Ventas de productos y servicios', TipoResultado::Ingreso, SeccionFlujo::Operacion],
        'anticipos_clientes' => ['Anticipos y saldos a favor de clientes', TipoResultado::Pasivo, SeccionFlujo::Operacion],
        'inventario_materiales' => ['Compras de inventario', TipoResultado::Inventario, SeccionFlujo::Operacion],
        'gastos_operativos' => ['Gastos operativos generales', TipoResultado::GastoOperativo, SeccionFlujo::Operacion],
        'comisiones_pasarela' => ['Comisiones de pasarela de pago', TipoResultado::GastoOperativo, SeccionFlujo::Operacion],
        'envios' => ['Envíos absorbidos (guías)', TipoResultado::GastoOperativo, SeccionFlujo::Operacion],
        'mermas' => ['Mermas', TipoResultado::GastoOperativo, SeccionFlujo::Ninguna],
        'depreciacion' => ['Depreciación gerencial', TipoResultado::GastoOperativo, SeccionFlujo::Ninguna],
        'maquinaria' => ['Maquinaria y equipo', TipoResultado::ActivoFijo, SeccionFlujo::Inversion],
        'prestamos_bancarios' => ['Préstamos recibidos (capital)', TipoResultado::Pasivo, SeccionFlujo::Financiamiento],
        'intereses_prestamos' => ['Intereses y comisiones de préstamos', TipoResultado::GastoFinanciero, SeccionFlujo::Financiamiento],
        'aportaciones_capital' => ['Aportaciones de capital', TipoResultado::Capital, SeccionFlujo::Financiamiento],
        'retiros_capital' => ['Retiros de capital', TipoResultado::Capital, SeccionFlujo::Financiamiento],
        'transferencias_internas' => ['Transferencias entre cuentas propias', TipoResultado::Neutro, SeccionFlujo::Ninguna],
    ];

    /**
     * @var array<string, array{0: string, 1: string}>
     */
    public const array SERIES_FOLIO = [
        'pago' => ['Pagos y cobros', 'PAG-'],
        'documento_saldo' => ['Documentos de saldo (CxC, CxP, préstamos)', 'DOC-'],
        'transferencia_interna' => ['Transferencias internas', 'TRF-'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIAS_SISTEMA as $clave => [$nombre, $tipo, $seccion]) {
            CategoriaFinanciera::query()->firstOrCreate(
                ['clave' => $clave],
                ['nombre' => $nombre, 'tipo_resultado' => $tipo, 'seccion_flujo' => $seccion, 'activa' => true],
            )->forceFill(['es_sistema' => true])->saveQuietly();
        }

        foreach (self::SERIES_FOLIO as $clave => [$nombre, $prefijo]) {
            SecuenciaFolio::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'prefijo' => $prefijo]);
        }
    }
}
