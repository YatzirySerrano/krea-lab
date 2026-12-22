<?php

namespace App\Enums;

/**
 * Tipos de documento de una máquina. Las facturas contienen costos: solo las descarga quien gestiona documentos.
 */
enum TipoDocumentoMaquina: string
{
    case Manual = 'manual';
    case Factura = 'factura';
    case Garantia = 'garantia';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Factura => 'Factura',
            self::Garantia => 'Garantía',
            self::Otro => 'Otro',
        };
    }

    public function esRestringido(): bool
    {
        return $this === self::Factura;
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
