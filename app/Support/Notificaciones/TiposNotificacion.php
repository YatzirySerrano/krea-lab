<?php

namespace App\Support\Notificaciones;

/**
 * Catálogo de tipos de notificación interna y sus canales. Cada módulo que envía notificaciones registra aquí su tipo
 * (clave usada en `toArray()['tipo']` y en `RespetaPreferencias::tipoNotificacion()`).
 *
 * `canales` son los permitidos; `predeterminados` los activos cuando el usuario no ha elegido.
 */
final class TiposNotificacion
{
    public const string CANAL_SISTEMA = 'database';

    public const string CANAL_CORREO = 'mail';

    /**
     * @return array<string, array{etiqueta: string, descripcion: string, canales: list<string>, predeterminados: list<string>}>
     */
    public static function todos(): array
    {
        return [
            'inventario_bajo' => [
                'etiqueta' => 'Inventario bajo',
                'descripcion' => 'Un material o producto quedó por debajo de su existencia mínima.',
                'canales' => [self::CANAL_SISTEMA, self::CANAL_CORREO],
                'predeterminados' => [self::CANAL_SISTEMA],
            ],
            'mantenimiento_preventivo' => [
                'etiqueta' => 'Mantenimiento preventivo',
                'descripcion' => 'Una máquina se acerca a su mantenimiento preventivo o ya lo tiene vencido.',
                'canales' => [self::CANAL_SISTEMA, self::CANAL_CORREO],
                'predeterminados' => [self::CANAL_SISTEMA],
            ],
            'exportacion_lista' => [
                'etiqueta' => 'Exportación lista',
                'descripcion' => 'Una exportación de reporte en cola terminó y está lista para descargar.',
                'canales' => [self::CANAL_SISTEMA, self::CANAL_CORREO],
                'predeterminados' => [self::CANAL_SISTEMA],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function etiquetasCanales(): array
    {
        return [self::CANAL_SISTEMA => 'Centro de notificaciones', self::CANAL_CORREO => 'Correo electrónico'];
    }

    public static function existe(string $tipo): bool
    {
        return array_key_exists($tipo, self::todos());
    }
}
