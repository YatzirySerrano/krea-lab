<?php

namespace App\Services\Reportes\Finanzas;

use App\Enums\NaturalezaDocumento;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;

/**
 * Antigüedad de saldos abiertos al día de hoy, documento por documento, tomada tal cual de
 * `IndicadoresFinancieros::antiguedadSaldos()` (la misma que muestra el tablero financiero).
 */
abstract class AntiguedadSaldos extends Reporte
{
    public const array TRAMOS = [
        'corriente' => 'Al corriente',
        'd1_30' => '1–30 días',
        'd31_60' => '31–60 días',
        'd61_90' => '61–90 días',
        'mas_90' => 'Más de 90 días',
    ];

    public function __construct(private readonly IndicadoresFinancieros $indicadores) {}

    abstract protected function naturaleza(): NaturalezaDocumento;

    public function grupo(): string
    {
        return 'Finanzas';
    }

    public function permisos(): array
    {
        return ['finanzas.reportes.consultar'];
    }

    public function leyenda(): ?string
    {
        return self::LEYENDA_GERENCIAL;
    }

    public function filtros(): array
    {
        return [Filtro::seleccion('tramo', 'Antigüedad', array_map(
            fn (string $valor, string $etiqueta): array => ['valor' => $valor, 'etiqueta' => $etiqueta],
            array_keys(self::TRAMOS),
            self::TRAMOS,
        ))];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('folio', 'Folio', 16),
            Columna::texto('contraparte', $this->naturaleza() === NaturalezaDocumento::PorCobrar ? 'Cliente' : 'Proveedor', 30),
            Columna::texto('concepto', 'Concepto', 36),
            Columna::fecha('fecha_documento', 'Fecha'),
            Columna::fecha('fecha_vencimiento', 'Vencimiento'),
            Columna::entero('dias_vencido', 'Días vencido'),
            Columna::texto('tramo', 'Antigüedad', 16),
            Columna::centavos('total_centavos', 'Total'),
            Columna::centavos('saldo_centavos', 'Saldo'),
        ];
    }

    public function notas(): array
    {
        return ['Saldos abiertos al día de hoy. Los días vencidos se cuentan desde el vencimiento o, si no tiene, desde la fecha del documento.'];
    }

    public function fuente(FiltrosReporte $filtros): array
    {
        $tramo = $filtros->valor('tramo');
        $filas = [];

        foreach ($this->indicadores->antiguedadSaldos($this->naturaleza())['documentos'] as $documento) {
            if ($tramo !== null && $documento['grupo'] !== $tramo) {
                continue;
            }

            $filas[] = [...$documento, 'tramo' => self::TRAMOS[$documento['grupo']] ?? $documento['grupo']];
        }

        return $filas;
    }
}
