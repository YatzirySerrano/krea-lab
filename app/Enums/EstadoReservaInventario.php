<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de una reserva de inventario. Solo `activa` y `confirmada` apartan existencias.
 */
enum EstadoReservaInventario: string
{
    use OpcionesEnum;

    case Activa = 'activa';
    case Confirmada = 'confirmada';
    case Consumida = 'consumida';
    case Liberada = 'liberada';
    case Expirada = 'expirada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activa => 'Activa (espera pago)',
            self::Confirmada => 'Confirmada (pagada)',
            self::Consumida => 'Consumida por la venta',
            self::Liberada => 'Liberada',
            self::Expirada => 'Expirada',
        };
    }

    public function aparta(): bool
    {
        return $this === self::Activa || $this === self::Confirmada;
    }

    /**
     * @return list<string>
     */
    public static function vigentes(): array
    {
        return [self::Activa->value, self::Confirmada->value];
    }
}
