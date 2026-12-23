<?php

namespace App\Services\Reportes\Produccion;

use App\Enums\EstadoOrdenProduccion;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Órdenes de producción creadas en el periodo con avance y, con `produccion.costos.consultar`, costo estándar
 * congelado al planificar, costo real al finalizar y su varianza (real − estándar).
 */
class OrdenesProduccion extends Reporte
{
    public const string PERMISO_COSTOS = 'produccion.costos.consultar';

    public function clave(): string
    {
        return 'produccion-ordenes';
    }

    public function titulo(): string
    {
        return 'Órdenes de producción y varianzas';
    }

    public function descripcion(): string
    {
        return 'Avance por orden; costo estándar, real y varianza con permiso de costos.';
    }

    public function grupo(): string
    {
        return 'Producción';
    }

    public function permisos(): array
    {
        return ['reportes.produccion.consultar'];
    }

    public function filtros(): array
    {
        return [
            Filtro::rango('Creadas en'),
            Filtro::seleccion('estado', 'Estado', EstadoOrdenProduccion::opciones()),
        ];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('folio', 'Folio', 16),
            Columna::texto('producto', 'Producto', 36),
            Columna::texto('estado', 'Estado', 16),
            Columna::texto('maquina', 'Máquina', 18),
            Columna::fecha('fecha_compromiso', 'Compromiso'),
            Columna::cantidad('cantidad_planeada', 'Planeada', true),
            Columna::cantidad('cantidad_aprobada', 'Aprobada', true),
            Columna::cantidad('cantidad_rechazada', 'Rechazada', true),
            Columna::fechaHora('finalizada_en', 'Finalizada'),
            Columna::centavos('costo_estimado_total_centavos', 'Costo estándar')->requiere(self::PERMISO_COSTOS),
            Columna::centavos('costo_real_total_centavos', 'Costo real')->requiere(self::PERMISO_COSTOS),
            Columna::centavos('varianza_centavos', 'Varianza')->requiere(self::PERMISO_COSTOS),
            Columna::porcentaje('varianza_porcentaje', 'Varianza %')->requiere(self::PERMISO_COSTOS),
        ];
    }

    public function notas(): array
    {
        return [
            'Varianza = costo real − costo estándar, solo en órdenes con ambos costos. Positiva: costó más de lo estimado.',
            'Varianza % = varianza ÷ costo estándar (por orden; no se calcula en el total).',
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return DB::table('ordenes_produccion')
            ->join('productos', 'productos.id', '=', 'ordenes_produccion.producto_id')
            ->join('variantes_producto', 'variantes_producto.id', '=', 'ordenes_produccion.variante_producto_id')
            ->leftJoin('maquinas', 'maquinas.id', '=', 'ordenes_produccion.maquina_id')
            ->where('ordenes_produccion.created_at', '>=', $rango->desde)->where('ordenes_produccion.created_at', '<', $rango->hasta)
            ->when($filtros->valor('estado'), fn (Builder $q, string $estado) => $q->where('ordenes_produccion.estado', $estado))
            ->select([
                'ordenes_produccion.id', 'ordenes_produccion.folio', 'productos.nombre AS producto_nombre', 'variantes_producto.nombre AS variante_nombre',
                'ordenes_produccion.estado AS estado_orden', 'maquinas.nombre AS maquina', 'ordenes_produccion.fecha_compromiso',
                'ordenes_produccion.cantidad_planeada', 'ordenes_produccion.cantidad_aprobada', 'ordenes_produccion.cantidad_rechazada',
                'ordenes_produccion.finalizada_en', 'ordenes_produccion.costo_estimado_total_centavos', 'ordenes_produccion.costo_real_total_centavos',
            ])
            ->selectRaw('CASE WHEN ordenes_produccion.costo_real_total_centavos IS NOT NULL AND ordenes_produccion.costo_estimado_total_centavos IS NOT NULL '
                .'THEN ordenes_produccion.costo_real_total_centavos - ordenes_produccion.costo_estimado_total_centavos END AS varianza_centavos')
            ->selectRaw('CASE WHEN ordenes_produccion.costo_real_total_centavos IS NOT NULL AND ordenes_produccion.costo_estimado_total_centavos IS NOT NULL '
                .'THEN ordenes_produccion.costo_estimado_total_centavos END AS estandar_con_real_centavos')
            ->orderByDesc('ordenes_produccion.id');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('estado_orden', $fila)) {
            $fila['estado'] = EstadoOrdenProduccion::tryFrom((string) $fila['estado_orden'])?->etiqueta();
            $variante = is_string($fila['variante_nombre'] ?? null) && $fila['variante_nombre'] !== '' ? " — {$fila['variante_nombre']}" : '';
            $fila['producto'] = $fila['producto_nombre'].$variante;
        }

        $varianza = self::centavosDe($fila, 'varianza_centavos');
        $estandar = self::centavosDe($fila, 'estandar_con_real_centavos');
        $fila['varianza_porcentaje'] = $varianza !== null && $estandar !== null && $estandar !== 0
            ? IndicadoresFinancieros::porcentaje(Decimal::dividir((string) $varianza, (string) $estandar))
            : null;

        return $fila;
    }
}
