<?php

namespace App\Enums;

/**
 * Lista cerrada de tipos de sección del contrato `resources/js/types/contenido.ts`.
 *
 * Cada tipo define sus variantes de presentación (la primera es la predeterminada) y los efectos que el
 * administrador puede activar. Los datos de cada tipo se validan en `App\Services\Contenido\Secciones\EsquemaSecciones`.
 */
enum TipoSeccion: string
{
    case Hero = 'hero';
    case Manifiesto = 'manifiesto';
    case IndiceLineas = 'indice_lineas';
    case Marquee = 'marquee';
    case Proceso = 'proceso';
    case Productos = 'productos';
    case Colecciones = 'colecciones';
    case TextoMedio = 'texto_medio';
    case Capas = 'capas';
    case Preguntas = 'preguntas';
    case Llamado = 'llamado';
    case TextoLargo = 'texto_largo';
    case Galeria = 'galeria';
    case Personalizacion = 'personalizacion';
    case Envios = 'envios';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Hero => 'Portada (hero)',
            self::Manifiesto => 'Manifiesto',
            self::IndiceLineas => 'Índice de líneas de negocio',
            self::Marquee => 'Texto en movimiento',
            self::Proceso => 'Proceso',
            self::Productos => 'Productos',
            self::Colecciones => 'Colecciones',
            self::TextoMedio => 'Texto con imagen',
            self::Capas => 'Capas (decorativa)',
            self::Preguntas => 'Preguntas frecuentes',
            self::Llamado => 'Llamado a la acción',
            self::TextoLargo => 'Texto largo',
            self::Galeria => 'Galería fotográfica',
            self::Personalizacion => 'Personalización (pasos)',
            self::Envios => 'Envíos',
        };
    }

    /**
     * Variantes de presentación predefinidas. La primera es la predeterminada.
     *
     * @return non-empty-list<string>
     */
    public function variantes(): array
    {
        return match ($this) {
            self::Hero => ['escena', 'imagen', 'tipografico'],
            self::Manifiesto => ['centrado', 'dividido'],
            self::IndiceLineas => ['lista', 'rejilla'],
            self::Marquee => ['predeterminada'],
            self::Proceso => ['secuencia', 'rejilla'],
            self::Productos => ['rejilla', 'carrusel'],
            self::Colecciones => ['rejilla', 'destacada'],
            self::TextoMedio => ['medio_derecha', 'medio_izquierda'],
            self::Capas => ['predeterminada'],
            self::Preguntas => ['acordeon', 'dos_columnas'],
            self::Llamado => ['centrado', 'banda'],
            self::TextoLargo => ['angosto', 'amplio'],
            self::Galeria => ['mosaico', 'franja'],
            self::Personalizacion => ['pasos', 'dividida'],
            self::Envios => ['lista'],
        };
    }

    /**
     * Efectos booleanos que admite el tipo. `revelado` y `parallax` aplican a todos.
     *
     * @return list<'revelado'|'parallax'|'escena3d'|'fijar'>
     */
    public function efectosPermitidos(): array
    {
        return match ($this) {
            self::Hero => ['revelado', 'parallax', 'escena3d'],
            self::Manifiesto, self::Proceso => ['revelado', 'parallax', 'fijar'],
            default => ['revelado', 'parallax'],
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string, variantes: list<string>, efectos: list<string>}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => [
            'valor' => $caso->value,
            'etiqueta' => $caso->etiqueta(),
            'variantes' => $caso->variantes(),
            'efectos' => $caso->efectosPermitidos(),
        ], self::cases());
    }
}
