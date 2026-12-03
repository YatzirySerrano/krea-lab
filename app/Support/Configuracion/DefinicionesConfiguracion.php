<?php

namespace App\Support\Configuracion;

/**
 * Definición tipada de las configuraciones globales escalares.
 *
 * Solo se pueden leer y guardar claves declaradas aquí; cada una trae sus reglas de validación.
 * Ningún valor comercial tiene predeterminado inventado: arrancan vacíos.
 */
final class DefinicionesConfiguracion
{
    /**
     * @return array<string, array{etiqueta: string, permiso_consultar: string, permiso_editar: string, campos: array<string, array{etiqueta: string, reglas: list<string>, cifrado?: bool, ayuda?: string}>}>
     */
    public static function grupos(): array
    {
        return [
            'empresa' => [
                'etiqueta' => 'Datos de la empresa',
                'permiso_consultar' => 'configuracion.empresa.consultar',
                'permiso_editar' => 'configuracion.empresa.editar',
                'campos' => [
                    'nombre_comercial' => ['etiqueta' => 'Nombre comercial', 'reglas' => ['nullable', 'string', 'max:120']],
                    'razon_social' => ['etiqueta' => 'Razón social', 'reglas' => ['nullable', 'string', 'max:200']],
                    'rfc' => [
                        'etiqueta' => 'RFC',
                        'reglas' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z\d]{3}$/u'],
                        'ayuda' => 'Persona moral: 12 caracteres; persona física: 13.',
                    ],
                    'regimen_fiscal' => ['etiqueta' => 'Régimen fiscal', 'reglas' => ['nullable', 'string', 'max:120']],
                    'domicilio_fiscal' => ['etiqueta' => 'Domicilio fiscal', 'reglas' => ['nullable', 'string', 'max:500']],
                    'telefono' => ['etiqueta' => 'Teléfono de contacto', 'reglas' => ['nullable', 'string', 'max:30']],
                    'correo_contacto' => ['etiqueta' => 'Correo de contacto', 'reglas' => ['nullable', 'email', 'max:255']],
                    'horario_atencion' => ['etiqueta' => 'Horario de atención', 'reglas' => ['nullable', 'string', 'max:300']],
                ],
            ],
            'auditoria' => [
                'etiqueta' => 'Retención de auditoría',
                'permiso_consultar' => 'seguridad.auditoria.consultar',
                'permiso_editar' => 'seguridad.auditoria.configurar_retencion',
                'campos' => [
                    'retencion_meses' => [
                        'etiqueta' => 'Meses de retención',
                        'reglas' => ['nullable', 'integer', 'min:24', 'max:240'],
                        'ayuda' => 'Vacío = conservar indefinidamente. Mínimo 24 meses. El sistema no elimina registros automáticamente: '
                            .'una depuración futura exigirá exportar y resguardar la evidencia antes de ejecutarse.',
                    ],
                ],
            ],
        ];
    }

    public static function existe(string $grupo, ?string $clave = null): bool
    {
        $grupos = self::grupos();

        if (! array_key_exists($grupo, $grupos)) {
            return false;
        }

        return $clave === null || array_key_exists($clave, $grupos[$grupo]['campos']);
    }
}
