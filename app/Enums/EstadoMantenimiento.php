<?php

namespace App\Enums;

/**
 * programado → en_proceso → completado; programado/en_proceso → cancelado. Completado y cancelado son finales.
 */
enum EstadoMantenimiento: string
{
    case Programado = 'programado';
    case EnProceso = 'en_proceso';
    case Completado = 'completado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Programado => 'Programado',
            self::EnProceso => 'En proceso',
            self::Completado => 'Completado',
            self::Cancelado => 'Cancelado',
        };
    }

    public function puedeTransicionarA(self $destino): bool
    {
        return match ($this) {
            self::Programado => in_array($destino, [self::EnProceso, self::Completado, self::Cancelado], true),
            self::EnProceso => in_array($destino, [self::Completado, self::Cancelado], true),
            self::Completado, self::Cancelado => false,
        };
    }

    public function esAbierto(): bool
    {
        return $this === self::Programado || $this === self::EnProceso;
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
