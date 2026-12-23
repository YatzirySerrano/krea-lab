<?php

namespace App\Services\Costeo;

use App\Enums\ClaveTarifaCosteo;
use App\Enums\TipoComponenteReceta;
use App\Enums\TipoTiempoProduccion;
use App\Models\ConsumoOrdenProduccion;
use App\Models\OrdenProduccion;
use App\Models\TiempoOrdenProduccion;
use App\Support\Decimal;

/**
 * Costo real y varianzas de una OP contra su instantánea estándar congelada (PRODUCTION.md §5–§6).
 *
 * Costo real:
 *   materiales/insumos/empaque = Σ `consumos_orden_produccion.costo_total_centavos` por tipo (lo que salió del
 *     almacén a CPP; fuente: movimientos de inventario). Es lo único capitalizable (§5.3).
 *   máquina   = Σ por operación minutos reales / 60 × tarifa de máquina congelada de esa operación.
 *   mano_obra = Σ minutos reales / 60 × tarifa de mano de obra congelada.
 *   indirectos = (materiales + máquina + mano_obra) × indirectos% + horas de máquina reales × indirectos por hora.
 *   otros     = unidades producidas × `otros_unidad` congelada.
 * Las tarifas son las de la instantánea: así las varianzas de máquina y mano de obra miden solo eficiencia y nunca
 * cambian con tarifas nuevas.
 *
 * Varianzas (positivo = desfavorable), §6:
 *   cantidad_material = Σ (real − estimada) × costo_estimado_unitario
 *   precio_material   = Σ (costo_real_unitario − costo_estimado_unitario) × real
 *   tiempo_maquina    = Σ por operación (minutos reales − estimados) / 60 × tarifa de máquina
 *   mano_obra         = (minutos reales − estimados) / 60 × tarifa de mano de obra
 *   rendimiento       = (unidades planeadas − aprobadas) × costo unitario estimado
 * BCMath a escala 8; half-up a centavo solo en el total de cada concepto. Un concepto sin tarifa congelada es null
 * (nunca se calcula con ceros).
 *
 * @phpstan-type CostoReal array{materiales: int, insumos: int, empaque: int, maquina: int|null, mano_obra: int|null, indirectos: int|null, otros: int|null, total: int|null, capitalizable: int}
 * @phpstan-type Varianzas array{cantidad_material: int|null, precio_material: int|null, tiempo_maquina: int|null, mano_obra: int|null, rendimiento: int|null, total: int}
 */
final class CostoRealOrdenProduccion
{
    private const int ESCALA = 8;

    /**
     * @return array{real: CostoReal, varianzas: Varianzas, minutos: array{maquina_estimados: string, maquina_reales: string, mano_obra_estimados: string, mano_obra_reales: string}, consumos: list<array{consumo_id: int, varianza_cantidad_centavos: int|null, varianza_precio_centavos: int|null}>}
     */
    public function calcular(OrdenProduccion $orden): array
    {
        $orden->loadMissing(['consumos', 'tiempos']);
        $instantanea = $orden->instantanea_costo_estandar ?? [];
        $tarifas = is_array($instantanea['tarifas'] ?? null) ? $instantanea['tarifas'] : [];
        $tarifa = fn (ClaveTarifaCosteo $clave): ?string => isset($tarifas[$clave->value]['valor']) ? (string) $tarifas[$clave->value]['valor'] : null;

        $materiales = ['materiales' => 0, 'insumos' => 0, 'empaque' => 0];
        $varianzaCantidad = '0';
        $varianzaPrecio = '0';
        $varianzaMaterialCompleta = true;
        $detalleConsumos = [];

        /** @var ConsumoOrdenProduccion $consumo */
        foreach ($orden->consumos as $consumo) {
            $grupo = match ($consumo->tipo) {
                TipoComponenteReceta::Material => 'materiales',
                TipoComponenteReceta::Insumo => 'insumos',
                TipoComponenteReceta::Empaque => 'empaque',
            };
            $materiales[$grupo] += $consumo->costo_total_centavos;

            $real = $consumo->cantidadConsumida();
            $estimado = $consumo->costo_estimado_unitario_centavos;
            $vCantidad = null;
            $vPrecio = null;

            if ($estimado !== null && Decimal::esPositivo($estimado)) {
                $vCantidad = Decimal::multiplicar(Decimal::restar($real, $consumo->cantidad_estimada, self::ESCALA), $estimado, self::ESCALA);
                $costoRealUnitario = Decimal::esPositivo($real)
                    ? Decimal::dividir((string) $consumo->costo_total_centavos, $real, self::ESCALA)
                    : $estimado;
                $vPrecio = Decimal::multiplicar(Decimal::restar($costoRealUnitario, $estimado, self::ESCALA), $real, self::ESCALA);
                $varianzaCantidad = Decimal::sumar($varianzaCantidad, $vCantidad, self::ESCALA);
                $varianzaPrecio = Decimal::sumar($varianzaPrecio, $vPrecio, self::ESCALA);
            } else {
                $varianzaMaterialCompleta = false;
            }

            $detalleConsumos[] = [
                'consumo_id' => $consumo->id,
                'varianza_cantidad_centavos' => $vCantidad === null ? null : Decimal::redondearEntero($vCantidad),
                'varianza_precio_centavos' => $vPrecio === null ? null : Decimal::redondearEntero($vPrecio),
            ];
        }

        $tiempos = $orden->tiempos->filter(fn (TiempoOrdenProduccion $t): bool => $t->anulado_en === null);
        $operaciones = is_array($instantanea['operaciones'] ?? null) ? $instantanea['operaciones'] : [];

        $minutosMaquinaEstimados = '0';
        $minutosMaquinaReales = '0';
        $importeMaquina = '0';
        $varianzaMaquina = '0';
        $maquinaCompleta = true;
        $minutosManoObraEstimados = '0';

        foreach ($operaciones as $operacion) {
            $estimados = Decimal::multiplicar((string) ($operacion['horas_maquina'] ?? '0'), '60', self::ESCALA);
            $minutosManoObraEstimados = Decimal::sumar($minutosManoObraEstimados, Decimal::multiplicar((string) ($operacion['horas_mano_obra'] ?? '0'), '60', self::ESCALA), self::ESCALA);
            $reales = '0';

            foreach ($tiempos as $tiempo) {
                if ($tiempo->tipo === TipoTiempoProduccion::Maquina && $tiempo->operacion_receta_id === ($operacion['operacion_receta_id'] ?? null)) {
                    $reales = Decimal::sumar($reales, $tiempo->minutos, self::ESCALA);
                }
            }

            $minutosMaquinaEstimados = Decimal::sumar($minutosMaquinaEstimados, $estimados, self::ESCALA);
            $minutosMaquinaReales = Decimal::sumar($minutosMaquinaReales, $reales, self::ESCALA);

            if (! Decimal::esPositivo($estimados) && ! Decimal::esPositivo($reales)) {
                continue;
            }

            $tarifaOperacion = $operacion['tarifa_maquina_centavos_por_hora']['total'] ?? null;

            if ($tarifaOperacion === null) {
                $maquinaCompleta = false;

                continue;
            }

            $importeMaquina = Decimal::sumar($importeMaquina, Decimal::dividir(Decimal::multiplicar($reales, (string) $tarifaOperacion, self::ESCALA), '60', self::ESCALA), self::ESCALA);
            $varianzaMaquina = Decimal::sumar($varianzaMaquina, Decimal::dividir(Decimal::multiplicar(Decimal::restar($reales, $estimados, self::ESCALA), (string) $tarifaOperacion, self::ESCALA), '60', self::ESCALA), self::ESCALA);
        }

        $minutosManoObraReales = '0';

        foreach ($tiempos as $tiempo) {
            if ($tiempo->tipo === TipoTiempoProduccion::ManoObra) {
                $minutosManoObraReales = Decimal::sumar($minutosManoObraReales, $tiempo->minutos, self::ESCALA);
            }
        }

        $tarifaManoObra = $tarifa(ClaveTarifaCosteo::ManoObraHora);
        $importeManoObra = null;
        $varianzaManoObra = null;

        if ($tarifaManoObra !== null) {
            $importeManoObra = Decimal::dividir(Decimal::multiplicar($minutosManoObraReales, $tarifaManoObra, self::ESCALA), '60', self::ESCALA);
            $varianzaManoObra = Decimal::dividir(Decimal::multiplicar(Decimal::restar($minutosManoObraReales, $minutosManoObraEstimados, self::ESCALA), $tarifaManoObra, self::ESCALA), '60', self::ESCALA);
        } elseif (! Decimal::esPositivo($minutosManoObraReales) && ! Decimal::esPositivo($minutosManoObraEstimados)) {
            $importeManoObra = '0';
            $varianzaManoObra = '0';
        }

        $importeMaquinaFinal = $maquinaCompleta ? $importeMaquina : null;
        $importeIndirectos = null;
        $porcentaje = $tarifa(ClaveTarifaCosteo::IndirectosPorcentaje);
        $porHora = $tarifa(ClaveTarifaCosteo::IndirectosHora);

        if ($importeMaquinaFinal !== null && $importeManoObra !== null && ($porcentaje !== null || $porHora !== null)) {
            $importeIndirectos = '0';
            $materialesTotal = (string) ($materiales['materiales']);

            if ($porcentaje !== null) {
                $base = Decimal::sumar(Decimal::sumar($materialesTotal, $importeMaquinaFinal, self::ESCALA), $importeManoObra, self::ESCALA);
                $importeIndirectos = Decimal::dividir(Decimal::multiplicar($base, $porcentaje, self::ESCALA), '100', self::ESCALA);
            }

            if ($porHora !== null) {
                $horas = Decimal::dividir($minutosMaquinaReales, '60', self::ESCALA);
                $importeIndirectos = Decimal::sumar($importeIndirectos, Decimal::multiplicar($horas, $porHora, self::ESCALA), self::ESCALA);
            }
        }

        $otrosTarifa = $tarifa(ClaveTarifaCosteo::OtrosUnidad);
        $otros = $otrosTarifa === null ? 0 : Decimal::redondearEntero(Decimal::multiplicar($orden->cantidad_producida, $otrosTarifa, self::ESCALA));

        $maquina = $importeMaquinaFinal === null ? null : Decimal::redondearEntero($importeMaquinaFinal);
        $manoObra = $importeManoObra === null ? null : Decimal::redondearEntero($importeManoObra);
        $indirectos = $importeIndirectos === null ? null : Decimal::redondearEntero($importeIndirectos);
        $capitalizable = $materiales['materiales'] + $materiales['insumos'] + $materiales['empaque'];
        $total = $maquina === null || $manoObra === null || $indirectos === null ? null : $capitalizable + $maquina + $manoObra + $indirectos + $otros;

        $costoUnitarioEstimado = $instantanea['costo_unitario_centavos'] ?? null;
        $rendimiento = $costoUnitarioEstimado === null ? null : Decimal::redondearEntero(Decimal::multiplicar(
            Decimal::restar($orden->cantidad_planeada, $orden->cantidad_aprobada, self::ESCALA), (string) $costoUnitarioEstimado, self::ESCALA,
        ));

        $varianzas = [
            'cantidad_material' => $varianzaMaterialCompleta ? Decimal::redondearEntero($varianzaCantidad) : null,
            'precio_material' => $varianzaMaterialCompleta ? Decimal::redondearEntero($varianzaPrecio) : null,
            'tiempo_maquina' => $maquinaCompleta ? Decimal::redondearEntero($varianzaMaquina) : null,
            'mano_obra' => $varianzaManoObra === null ? null : Decimal::redondearEntero($varianzaManoObra),
            'rendimiento' => $rendimiento,
        ];

        return [
            'real' => [
                ...$materiales,
                'maquina' => $maquina,
                'mano_obra' => $manoObra,
                'indirectos' => $indirectos,
                'otros' => $otros,
                'total' => $total,
                'capitalizable' => $capitalizable,
            ],
            'varianzas' => [...$varianzas, 'total' => array_sum(array_map(fn (?int $v): int => $v ?? 0, $varianzas))],
            'minutos' => [
                'maquina_estimados' => Decimal::normalizar($minutosMaquinaEstimados),
                'maquina_reales' => Decimal::normalizar($minutosMaquinaReales),
                'mano_obra_estimados' => Decimal::normalizar($minutosManoObraEstimados),
                'mano_obra_reales' => Decimal::normalizar($minutosManoObraReales),
            ],
            'consumos' => $detalleConsumos,
        ];
    }
}
