<?php

namespace App\Enums;

enum EstadoAlertaMantenimiento: string
{
    case Abierta = 'abierta';
    case Atendida = 'atendida';
    case Descartada = 'descartada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Abierta => 'Abierta',
            self::Atendida => 'Atendida',
            self::Descartada => 'Descartada',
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
