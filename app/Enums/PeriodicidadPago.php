<?php

namespace App\Enums;

/**
 * Periodicidad del sueldo base registrado (referencia interna, no nómina).
 */
enum PeriodicidadPago: string
{
    case Diaria = 'diaria';
    case Semanal = 'semanal';
    case Catorcenal = 'catorcenal';
    case Quincenal = 'quincenal';
    case Mensual = 'mensual';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Diaria => 'Diaria',
            self::Semanal => 'Semanal',
            self::Catorcenal => 'Catorcenal',
            self::Quincenal => 'Quincenal',
            self::Mensual => 'Mensual',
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
