<?php

namespace App\Enums;

enum TipoMantenimiento: string
{
    case Preventivo = 'preventivo';
    case Correctivo = 'correctivo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Preventivo => 'Preventivo',
            self::Correctivo => 'Correctivo',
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
