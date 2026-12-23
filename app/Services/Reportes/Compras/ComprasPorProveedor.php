<?php

namespace App\Services\Reportes\Compras;

use App\Enums\EstadoDocumentoSaldo;
use App\Enums\NaturalezaDocumento;
use App\Models\Proveedor;
use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Compras y gastos devengados por proveedor: documentos por pagar del periodo (nacen al recibir la mercancía o al
 * registrar el gasto, FINANCIAL_RULES §2.2), sin borradores, cancelados ni sus reversas. Las órdenes de compra no
 * recibidas son compromisos y no aparecen.
 *
 * Los importes son precios de adquisición: solo con `compras.precios.consultar`.
 */
class ComprasPorProveedor extends Reporte
{
    public function clave(): string
    {
        return 'compras-por-proveedor';
    }

    public function titulo(): string
    {
        return 'Compras por proveedor';
    }

    public function descripcion(): string
    {
        return 'Compras recibidas y gastos devengados por proveedor, con lo pagado y el saldo pendiente.';
    }

    public function grupo(): string
    {
        return 'Compras';
    }

    public function permisos(): array
    {
        return ['reportes.compras.consultar'];
    }

    public function leyenda(): ?string
    {
        return self::LEYENDA_GERENCIAL;
    }

    public function columnas(): array
    {
        return [
            Columna::texto('proveedor', 'Proveedor', 32),
            Columna::texto('rfc', 'RFC', 15),
            Columna::entero('documentos', 'Documentos', true),
            Columna::centavos('subtotal_centavos', 'Subtotal')->requiere('compras.precios.consultar'),
            Columna::centavos('impuesto_centavos', 'Impuestos')->requiere('compras.precios.consultar'),
            Columna::centavos('total_centavos', 'Total')->requiere('compras.precios.consultar'),
            Columna::centavos('saldo_centavos', 'Saldo pendiente')->requiere('compras.precios.consultar'),
        ];
    }

    public function notas(): array
    {
        return ['Por fecha del documento por pagar. El saldo pendiente es el actual, no al cierre del periodo.'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return DB::table('documentos_saldo')
            ->join('proveedores', 'proveedores.id', '=', 'documentos_saldo.contraparte_id')
            ->where('documentos_saldo.contraparte_type', (new Proveedor)->getMorphClass())
            ->where('documentos_saldo.naturaleza', NaturalezaDocumento::PorPagar->value)
            ->where('documentos_saldo.estado', '!=', EstadoDocumentoSaldo::Borrador->value)
            ->whereNull('documentos_saldo.revierte_a_id')
            ->whereNull('documentos_saldo.cancelado_en')
            ->where('documentos_saldo.fecha_documento', '>=', $rango->desde)->where('documentos_saldo.fecha_documento', '<', $rango->hasta)
            ->groupBy('proveedores.id', 'proveedores.nombre_comercial', 'proveedores.rfc')
            ->selectRaw('proveedores.nombre_comercial AS proveedor, proveedores.rfc AS rfc, COUNT(*) AS documentos, '
                .'SUM(documentos_saldo.subtotal_centavos) AS subtotal_centavos, SUM(documentos_saldo.impuesto_centavos) AS impuesto_centavos, '
                .'SUM(documentos_saldo.total_centavos) AS total_centavos, SUM(documentos_saldo.saldo_centavos) AS saldo_centavos')
            ->orderBy('proveedores.nombre_comercial');
    }
}
