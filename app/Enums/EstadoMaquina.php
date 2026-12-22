<?php

namespace App\Enums;

/**
 * Estado operativo de una máquina. Solo `operativa` acepta producción; `baja` es final.
 */
enum EstadoMaquina: string
{
    case Operativa = 'operativa';
    case EnMantenimiento = 'en_mantenimiento';
    case FueraDeServicio = 'fuera_de_servicio';
    case Baja = 'baja';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Operativa => 'Operativa',
            self::EnMantenimiento => 'En mantenimiento',
            self::FueraDeServicio => 'Fuera de servicio',
            self::Baja => 'Baja',
        };
    }

    /**
     * Indica si una máquina en este estado puede iniciar trabajo de producción.
     */
    public function permiteProduccion(): bool
    {
        return $this === self::Operativa;
    }

    public function puedeTransicionarA(self $destino): bool
    {
        if ($this === $destino || $this === self::Baja) {
            return false;
        }

        return true;
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
