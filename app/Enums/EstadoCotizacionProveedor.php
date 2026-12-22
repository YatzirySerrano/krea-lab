<?php

namespace App\Enums;

/**
 * Estados de una cotización de proveedor: recibida → seleccionada (ganadora) → convertida (en orden de compra);
 * las demás cotizaciones de la misma solicitud quedan descartadas al seleccionar la ganadora.
 */
enum EstadoCotizacionProveedor: string
{
    case Recibida = 'recibida';
    case Seleccionada = 'seleccionada';
    case Descartada = 'descartada';
    case Convertida = 'convertida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Recibida => 'Recibida',
            self::Seleccionada => 'Seleccionada',
            self::Descartada => 'Descartada',
            self::Convertida => 'Convertida en orden',
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
