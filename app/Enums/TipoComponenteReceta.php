<?php

namespace App\Enums;

/**
 * Tipo de componente. Los tres son capitalizables (material + empaque + insumos inventariados, PRODUCTION.md §5.3).
 */
enum TipoComponenteReceta: string
{
    case Material = 'material';
    case Empaque = 'empaque';
    case Insumo = 'insumo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Material => 'Material',
            self::Empaque => 'Empaque',
            self::Insumo => 'Insumo',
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
