<?php

namespace App\Http\Controllers\Admin\Finanzas\Concerns;

use App\Enums\EstadoDocumentoSaldo;
use App\Enums\MetodoPago;
use App\Enums\TipoResultado;
use App\Models\CategoriaFinanciera;
use App\Models\Cliente;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\Proveedor;
use App\Services\Finanzas\RangoComercial;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Serialización compartida de registros comerciales y financieros para Inertia. Importes en centavos enteros;
 * fechas ya formateadas en la zona comercial. No calcula indicadores (eso vive en `IndicadoresFinancieros`).
 */
trait PresentaRegistros
{
    /**
     * @return array<string, mixed>
     */
    protected function pagoFila(Pago $pago): array
    {
        return [
            'id' => $pago->id,
            'folio' => $pago->folio,
            'fecha' => Formato::fechaHora($pago->fecha_pago),
            'tipo' => $pago->tipo->value,
            'tipo_etiqueta' => $pago->tipo->etiqueta(),
            'direccion' => $pago->direccion->value,
            'metodo_etiqueta' => $pago->metodo->etiqueta(),
            'cuenta' => $pago->cuenta->nombre ?? '—',
            'monto_centavos' => $pago->monto_centavos,
            'saldo_no_aplicado_centavos' => $pago->saldo_no_aplicado_centavos,
            'estado' => $pago->estado->value,
            'estado_etiqueta' => $pago->estado->etiqueta(),
            'es_reversa' => $pago->revierte_a_id !== null,
            'referencia' => $pago->referencia,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function documentoFila(DocumentoSaldo $documento): array
    {
        return [
            'id' => $documento->id,
            'folio' => $documento->folio,
            'naturaleza' => $documento->naturaleza->value,
            'concepto' => $documento->concepto,
            'contraparte' => $this->nombreContraparte($documento->contraparte),
            'categoria' => $documento->categoria->nombre ?? '—',
            'fecha' => RangoComercial::diaComercial($documento->fecha_documento),
            'vencimiento' => $documento->fecha_vencimiento?->toDateString(),
            'total_centavos' => $documento->total_centavos,
            'saldo_centavos' => $documento->saldo_centavos,
            'estado' => $documento->estado->value,
            'estado_etiqueta' => $documento->estado->etiqueta(),
            'es_reversa' => $documento->revierte_a_id !== null,
        ];
    }

    protected function nombreContraparte(?Model $contraparte): ?string
    {
        return match (true) {
            $contraparte instanceof Cliente => $contraparte->nombre,
            $contraparte instanceof Proveedor => $contraparte->nombre_comercial,
            default => null,
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    protected function opcionesCuentas(): array
    {
        return array_values(CuentaFinanciera::query()->where('activa', true)->orderBy('nombre')->get()
            ->map(fn (CuentaFinanciera $c): array => ['valor' => (string) $c->id, 'etiqueta' => "{$c->nombre} · {$c->tipo->etiqueta()}"])
            ->values()->all());
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    protected function opcionesMetodos(): array
    {
        return array_map(fn (MetodoPago $m): array => ['valor' => $m->value, 'etiqueta' => $m->etiqueta()], MetodoPago::cases());
    }

    /**
     * @return list<array{valor: string, etiqueta: string, tipo: string}>
     */
    protected function opcionesCategoriasGasto(): array
    {
        return array_values(CategoriaFinanciera::query()->where('activa', true)
            ->whereIn('tipo_resultado', TipoResultado::registrablesComoGasto())
            ->orderBy('nombre')->get()
            ->map(fn (CategoriaFinanciera $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre, 'tipo' => $c->tipo_resultado->etiqueta()])
            ->values()->all());
    }

    protected function hoyComercial(): string
    {
        return RangoComercial::diaComercial(CarbonImmutable::now());
    }

    protected function documentoAbierto(DocumentoSaldo $documento): bool
    {
        return in_array($documento->estado, [EstadoDocumentoSaldo::Pendiente, EstadoDocumentoSaldo::Parcial], true);
    }
}
