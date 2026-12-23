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
            'contacto_publico' => [
                'etiqueta' => 'Contacto público de la tienda',
                'permiso_consultar' => 'configuracion.empresa.consultar',
                'permiso_editar' => 'configuracion.empresa.editar',
                'campos' => [
                    'whatsapp' => [
                        'etiqueta' => 'WhatsApp',
                        'reglas' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
                        'ayuda' => 'Solo dígitos, con lada internacional (p. ej. 525512345678). Vacío = no se muestra.',
                    ],
                    'direccion_publica' => [
                        'etiqueta' => 'Dirección pública (taller o punto de entrega)',
                        'reglas' => ['nullable', 'string', 'max:300', 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'],
                        'ayuda' => 'Se publica en la tienda. Déjala vacía si no hay atención presencial.',
                    ],
                    'enlace_mapa' => ['etiqueta' => 'Enlace al mapa', 'reglas' => ['nullable', 'url:https', 'max:255']],
                ],
            ],
            'redes_sociales' => [
                'etiqueta' => 'Redes sociales oficiales',
                'permiso_consultar' => 'configuracion.empresa.consultar',
                'permiso_editar' => 'configuracion.empresa.editar',
                'campos' => [
                    'instagram' => ['etiqueta' => 'Instagram', 'reglas' => ['nullable', 'url:https', 'max:255'], 'ayuda' => 'Enlace https completo al perfil oficial.'],
                    'facebook' => ['etiqueta' => 'Facebook', 'reglas' => ['nullable', 'url:https', 'max:255']],
                    'tiktok' => ['etiqueta' => 'TikTok', 'reglas' => ['nullable', 'url:https', 'max:255']],
                    'youtube' => ['etiqueta' => 'YouTube', 'reglas' => ['nullable', 'url:https', 'max:255']],
                    'pinterest' => ['etiqueta' => 'Pinterest', 'reglas' => ['nullable', 'url:https', 'max:255']],
                    'linkedin' => ['etiqueta' => 'LinkedIn', 'reglas' => ['nullable', 'url:https', 'max:255']],
                ],
            ],
            'pie_pagina' => [
                'etiqueta' => 'Pie de página de la tienda',
                'permiso_consultar' => 'contenido.paginas.consultar',
                'permiso_editar' => 'contenido.paginas.editar',
                'campos' => [
                    'descripcion' => [
                        'etiqueta' => 'Descripción breve',
                        'reglas' => ['nullable', 'string', 'max:500', 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'],
                        'ayuda' => 'Texto plano bajo el logotipo. Vacío = no se muestra. Correo, teléfono y horario se toman de «Datos de la empresa»; '
                            .'las columnas de enlaces se generan con las páginas publicadas, el catálogo y la cuenta.',
                    ],
                    'leyenda' => [
                        'etiqueta' => 'Leyenda inferior',
                        'reglas' => ['nullable', 'string', 'max:300', 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'],
                        'ayuda' => 'Texto plano junto al aviso de derechos (p. ej. una nota legal aprobada). Vacío = no se muestra.',
                    ],
                ],
            ],
            'seo' => [
                'etiqueta' => 'SEO global de la tienda',
                'permiso_consultar' => 'contenido.seo.gestionar',
                'permiso_editar' => 'contenido.seo.gestionar',
                'campos' => [
                    'titulo_predeterminado' => [
                        'etiqueta' => 'Título predeterminado',
                        'reglas' => ['nullable', 'string', 'max:70', 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'],
                        'ayuda' => 'Se usa cuando una página no define su propio título SEO.',
                    ],
                    'descripcion_predeterminada' => [
                        'etiqueta' => 'Descripción predeterminada',
                        'reglas' => ['nullable', 'string', 'max:170', 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'],
                        'ayuda' => 'Meta descripción cuando la página no define la suya (máximo 170 caracteres).',
                    ],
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
