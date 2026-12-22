<?php

namespace App\Enums;

/**
 * Tipos de contrato laboral (clasificación interna; no sustituye asesoría legal).
 */
enum TipoContratoEmpleado: string
{
    case TiempoIndeterminado = 'tiempo_indeterminado';
    case TiempoDeterminado = 'tiempo_determinado';
    case ObraDeterminada = 'obra_determinada';
    case PeriodoPrueba = 'periodo_prueba';
    case CapacitacionInicial = 'capacitacion_inicial';
    case Honorarios = 'honorarios';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::TiempoIndeterminado => 'Tiempo indeterminado',
            self::TiempoDeterminado => 'Tiempo determinado',
            self::ObraDeterminada => 'Obra determinada',
            self::PeriodoPrueba => 'Periodo de prueba',
            self::CapacitacionInicial => 'Capacitación inicial',
            self::Honorarios => 'Honorarios',
            self::Otro => 'Otro',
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
