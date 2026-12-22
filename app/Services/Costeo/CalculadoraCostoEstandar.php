<?php

namespace App\Services\Costeo;

use App\Enums\ClaveTarifaCosteo;
use App\Enums\TipoComponenteReceta;
use App\Models\ComponenteReceta;
use App\Models\Maquina;
use App\Models\VersionReceta;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Costo estándar estimado (gerencial) de una versión de receta — PRODUCTION.md §5.
 *
 * material/insumos/empaque = Σ cantidad_por_unidad (convertida a la unidad del artículo) × cantidad × (1 + merma%) × CPP
 * máquina   = Σ horas × (depreciación + energía + operativo) por hora de la máquina de la operación
 *   depreciación/h = (costo_adquisicion − valor_residual) / vida_util_horas
 *   energía/h      = potencia_watts / 1000 × factor_uso_potencia × tarifa energia_kwh
 *   operativo/h    = maquinas.costo_operativo_centavos_por_hora (opcional)
 * mano_obra = Σ horas (operación + preparación) × tarifa mano_obra_hora
 * indirectos = (material + máquina + mano_obra) × indirectos% + horas_maquina × indirectos_hora
 * otros     = cantidad × tarifa otros_unidad (opcional)
 *
 * Lotes por operación = ⌈cantidad / unidades_por_lote⌉; minutos de máquina, preparación y mano de obra son por lote.
 * BCMath a escala 8; se redondea half-up a centavo solo el total de cada componente de costo (§5.1).
 * Capitalizable (valúa inventario, §5.3) = material + insumos + empaque; máquina, mano de obra, indirectos y otros no.
 */
class CalculadoraCostoEstandar
{
    private const int ESCALA = 8;

    public function __construct(private readonly ConvertidorUnidades $convertidor) {}

    public function calcular(VersionReceta $version, string $cantidad = '1', ?CarbonInterface $fecha = null): ResultadoCostoEstandar
    {
        $cantidad = Decimal::normalizar($cantidad, Decimal::ESCALA_CANTIDAD);

        if (! Decimal::esPositivo($cantidad)) {
            throw new InvalidArgumentException('La cantidad a costear debe ser mayor que cero.');
        }

        $fecha ??= now();
        $tarifas = TarifasVigentes::en($fecha);
        $faltantes = [];

        $version->loadMissing([
            'componentes.articulo.unidadMedida',
            'componentes.articulo.material',
            'componentes.articulo.variante.producto',
            'componentes.unidad',
            'operaciones.maquina',
            'operaciones.tipoMaquina',
        ]);

        /** @var array<string, string> $importes */
        $importes = ['materiales' => '0', 'insumos' => '0', 'empaque' => '0', 'maquina' => '0', 'mano_obra' => '0', 'indirectos' => '0', 'otros' => '0'];
        $mermaIncluida = '0';
        $componentes = [];

        $mermaGeneral = $tarifas->valor(ClaveTarifaCosteo::MermaPorcentaje);

        foreach ($version->componentes as $componente) {
            $linea = $this->costearComponente($componente, $cantidad, $mermaGeneral, $faltantes);
            $componentes[] = $linea['detalle'];

            $grupo = match ($componente->tipo) {
                TipoComponenteReceta::Material => 'materiales',
                TipoComponenteReceta::Insumo => 'insumos',
                TipoComponenteReceta::Empaque => 'empaque',
            };
            $importes[$grupo] = Decimal::sumar($importes[$grupo], $linea['importe'], self::ESCALA);
            $mermaIncluida = Decimal::sumar($mermaIncluida, $linea['merma'], self::ESCALA);
        }

        $tieneEmpaque = $version->componentes->contains(fn (ComponenteReceta $c): bool => $c->tipo === TipoComponenteReceta::Empaque);
        $empaqueGenerico = $tarifas->valor(ClaveTarifaCosteo::EmpaqueUnidad);

        if (! $tieneEmpaque && $empaqueGenerico !== null) {
            $importes['empaque'] = Decimal::multiplicar($empaqueGenerico, $cantidad, self::ESCALA);
        }

        $operaciones = [];
        $horasMaquinaTotal = '0';
        $tarifaManoObra = $tarifas->valor(ClaveTarifaCosteo::ManoObraHora);
        $tarifaEnergia = $tarifas->valor(ClaveTarifaCosteo::EnergiaKwh);

        foreach ($version->operaciones as $operacion) {
            $lotes = $this->lotes($cantidad, $operacion->unidades_por_lote);
            $horasMaquina = Decimal::dividir(Decimal::multiplicar($lotes, $operacion->minutos_maquina, self::ESCALA), '60', self::ESCALA);
            $minutosPersona = Decimal::sumar($operacion->minutos_mano_obra, $operacion->minutos_preparacion, self::ESCALA);
            $horasManoObra = Decimal::dividir(Decimal::multiplicar($lotes, $minutosPersona, self::ESCALA), '60', self::ESCALA);

            $tarifaMaquina = null;
            $importeMaquina = '0';

            if (Decimal::esPositivo($horasMaquina)) {
                $horasMaquinaTotal = Decimal::sumar($horasMaquinaTotal, $horasMaquina, self::ESCALA);

                if ($operacion->maquina === null) {
                    $faltantes[] = "Operación {$operacion->secuencia} «{$operacion->nombre}»: asigna una máquina para costear su tiempo.";
                } else {
                    $tarifaMaquina = $this->tarifaMaquina($operacion->maquina, $tarifaEnergia, $faltantes);

                    if ($tarifaMaquina !== null) {
                        $importeMaquina = Decimal::multiplicar($horasMaquina, $tarifaMaquina['total'], self::ESCALA);
                    }
                }
            }

            $importeManoObra = '0';

            if (Decimal::esPositivo($horasManoObra)) {
                if ($tarifaManoObra === null) {
                    $faltantes[] = 'Configura la tarifa de mano de obra por hora.';
                } else {
                    $importeManoObra = Decimal::multiplicar($horasManoObra, $tarifaManoObra, self::ESCALA);
                }
            }

            $importes['maquina'] = Decimal::sumar($importes['maquina'], $importeMaquina, self::ESCALA);
            $importes['mano_obra'] = Decimal::sumar($importes['mano_obra'], $importeManoObra, self::ESCALA);

            $operaciones[] = [
                'operacion_receta_id' => $operacion->id,
                'secuencia' => $operacion->secuencia,
                'nombre' => $operacion->nombre,
                'tipo_maquina' => $operacion->tipoMaquina?->nombre,
                'maquina_id' => $operacion->maquina?->id,
                'maquina' => $operacion->maquina?->nombre,
                'lotes' => $lotes,
                'horas_maquina' => $horasMaquina,
                'horas_mano_obra' => $horasManoObra,
                'tarifa_maquina_centavos_por_hora' => $tarifaMaquina,
                'importe_maquina' => $importeMaquina,
                'importe_mano_obra' => $importeManoObra,
            ];
        }

        $indirectosPorcentaje = $tarifas->valor(ClaveTarifaCosteo::IndirectosPorcentaje);
        $indirectosHora = $tarifas->valor(ClaveTarifaCosteo::IndirectosHora);

        if ($indirectosPorcentaje === null && $indirectosHora === null) {
            $faltantes[] = 'Configura los indirectos (porcentaje o por hora de máquina; puede ser 0).';
        }

        if ($indirectosPorcentaje !== null) {
            $base = Decimal::sumar(Decimal::sumar($importes['materiales'], $importes['maquina'], self::ESCALA), $importes['mano_obra'], self::ESCALA);
            $importes['indirectos'] = Decimal::dividir(Decimal::multiplicar($base, $indirectosPorcentaje, self::ESCALA), '100', self::ESCALA);
        }

        if ($indirectosHora !== null) {
            $importes['indirectos'] = Decimal::sumar($importes['indirectos'], Decimal::multiplicar($horasMaquinaTotal, $indirectosHora, self::ESCALA), self::ESCALA);
        }

        $otros = $tarifas->valor(ClaveTarifaCosteo::OtrosUnidad);

        if ($otros !== null) {
            $importes['otros'] = Decimal::multiplicar($otros, $cantidad, self::ESCALA);
        }

        if ($version->componentes->isEmpty() && $version->operaciones->isEmpty()) {
            $faltantes[] = 'La versión no tiene componentes ni operaciones.';
        }

        $faltantes = array_values(array_unique($faltantes));
        $completo = $faltantes === [];
        $totales = null;
        $costoUnitario = null;

        if ($completo) {
            $redondeados = array_map(fn (string $importe): int => Decimal::redondearEntero($importe), $importes);
            $capitalizable = $redondeados['materiales'] + $redondeados['insumos'] + $redondeados['empaque'];
            $noCapitalizable = $redondeados['maquina'] + $redondeados['mano_obra'] + $redondeados['indirectos'] + $redondeados['otros'];
            $total = $capitalizable + $noCapitalizable;

            $totales = [
                'materiales' => $redondeados['materiales'],
                'insumos' => $redondeados['insumos'],
                'empaque' => $redondeados['empaque'],
                'maquina' => $redondeados['maquina'],
                'mano_obra' => $redondeados['mano_obra'],
                'indirectos' => $redondeados['indirectos'],
                'otros' => $redondeados['otros'],
                'total' => $total,
                'capitalizable' => $capitalizable,
                'no_capitalizable' => $noCapitalizable,
            ];
            $costoUnitario = Decimal::dividir((string) $total, $cantidad, Decimal::ESCALA_COSTO);
        }

        return new ResultadoCostoEstandar(
            versionRecetaId: $version->id,
            cantidad: $cantidad,
            calculadoEn: now()->toIso8601String(),
            tarifasVigentesEn: $fecha->toIso8601String(),
            completo: $completo,
            faltantes: $faltantes,
            componentes: $componentes,
            operaciones: $operaciones,
            tarifas: $tarifas->instantanea(),
            importesSinRedondear: $importes,
            mermaIncluidaCentavos: $mermaIncluida,
            totales: $totales,
            costoUnitarioCentavos: $costoUnitario,
        );
    }

    /**
     * @param  list<string>  $faltantes
     * @return array{importe: string, merma: string, detalle: array<string, mixed>}
     */
    private function costearComponente(ComponenteReceta $componente, string $cantidad, ?string $mermaGeneral, array &$faltantes): array
    {
        $articulo = $componente->articulo;
        $nombre = $articulo->nombreVisible();
        $porUnidad = $this->convertidor->convertir($componente->cantidad, $componente->unidad, $articulo->unidadMedida);
        $merma = $componente->merma_porcentaje ?? $mermaGeneral ?? '0';
        $importe = '0';
        $mermaImporte = '0';
        $consumo = null;

        if ($porUnidad === null) {
            $faltantes[] = "«{$nombre}»: la unidad {$componente->unidad->clave} no se puede convertir a {$articulo->unidadMedida->clave}.";
        } else {
            $sinMerma = Decimal::multiplicar($porUnidad, $cantidad, self::ESCALA);
            $factor = Decimal::sumar('1', Decimal::dividir($merma, '100', self::ESCALA), self::ESCALA);
            $consumo = Decimal::multiplicar($sinMerma, $factor, self::ESCALA);

            if (! Decimal::esPositivo($articulo->costo_promedio)) {
                $faltantes[] = "«{$nombre}» no tiene costo promedio: registra su inventario inicial o una compra.";
            } else {
                $importe = Decimal::multiplicar($consumo, $articulo->costo_promedio, self::ESCALA);
                $mermaImporte = Decimal::multiplicar(Decimal::restar($consumo, $sinMerma, self::ESCALA), $articulo->costo_promedio, self::ESCALA);
            }
        }

        return [
            'importe' => $importe,
            'merma' => $mermaImporte,
            'detalle' => [
                'componente_receta_id' => $componente->id,
                'tipo' => $componente->tipo->value,
                'articulo_inventario_id' => $articulo->id,
                'descripcion' => $nombre,
                'cantidad_por_unidad' => $componente->cantidad,
                'unidad' => $componente->unidad->clave,
                'unidad_articulo' => $articulo->unidadMedida->clave,
                'merma_porcentaje' => Decimal::normalizar($merma, Decimal::ESCALA_COSTO),
                'consumo' => $consumo,
                'costo_centavos_por_unidad' => $articulo->costo_promedio,
                'importe' => $importe,
            ],
        ];
    }

    /**
     * @param  list<string>  $faltantes
     * @return array{depreciacion: string, energia: string, operativo: string, total: string}|null
     */
    private function tarifaMaquina(Maquina $maquina, ?string $tarifaEnergia, array &$faltantes): ?array
    {
        $completa = true;
        $depreciacion = '0';
        $energia = '0';

        if ($maquina->costo_adquisicion_centavos === null || $maquina->vida_util_horas === null || ! Decimal::esPositivo($maquina->vida_util_horas)) {
            $faltantes[] = "Máquina «{$maquina->nombre}»: registra costo de adquisición y vida útil en horas.";
            $completa = false;
        } else {
            $depreciable = $maquina->costo_adquisicion_centavos - ($maquina->valor_residual_centavos ?? 0);
            $depreciacion = Decimal::dividir((string) max(0, $depreciable), $maquina->vida_util_horas, self::ESCALA);
        }

        if ($maquina->potencia_watts === null) {
            $faltantes[] = "Máquina «{$maquina->nombre}»: registra su consumo eléctrico nominal (W).";
            $completa = false;
        } elseif ($tarifaEnergia === null) {
            $faltantes[] = 'Configura la tarifa de energía eléctrica por kWh.';
            $completa = false;
        } else {
            $kilowatts = Decimal::dividir($maquina->potencia_watts, '1000', self::ESCALA);
            $energia = Decimal::multiplicar(Decimal::multiplicar($kilowatts, $maquina->factor_uso_potencia, self::ESCALA), $tarifaEnergia, self::ESCALA);
        }

        if (! $completa) {
            return null;
        }

        $operativo = $maquina->costo_operativo_centavos_por_hora !== null
            ? Decimal::normalizar($maquina->costo_operativo_centavos_por_hora, self::ESCALA)
            : '0';

        return [
            'depreciacion' => $depreciacion,
            'energia' => $energia,
            'operativo' => $operativo,
            'total' => Decimal::sumar(Decimal::sumar($depreciacion, $energia, self::ESCALA), $operativo, self::ESCALA),
        ];
    }

    /**
     * ⌈cantidad / unidades_por_lote⌉ como cadena entera.
     */
    private function lotes(string $cantidad, string $unidadesPorLote): string
    {
        if (! Decimal::esPositivo($unidadesPorLote)) {
            return '1';
        }

        $cociente = Decimal::dividir($cantidad, $unidadesPorLote, self::ESCALA);
        $entero = Decimal::normalizar(explode('.', $cociente)[0], 0);

        return Decimal::comparar($cociente, $entero, self::ESCALA) > 0 ? Decimal::sumar($entero, '1', 0) : $entero;
    }
}
