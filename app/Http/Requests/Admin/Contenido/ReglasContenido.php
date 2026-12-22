<?php

namespace App\Http\Requests\Admin\Contenido;

use Illuminate\Validation\Rules\File;

/**
 * Reglas de validación compartidas por los formularios del CMS. Ningún campo admite HTML ni código.
 */
final class ReglasContenido
{
    /** Etiquetas HTML, comentarios y declaraciones. */
    public const string PATRON_HTML = '/<\s*\/?\s*[a-zA-Z!?][^>]*>/';

    /**
     * Enlaces permitidos: ruta interna (`/catalogo`), https, `mailto:` o `tel:`. Nunca `javascript:` ni `//`.
     */
    public const string PATRON_ENLACE = '/^(\/(?!\/)[^\s<>"\']*|https:\/\/[^\s<>"\']+|mailto:[^\s<>"\']+|tel:\+?[0-9 ()\-]{6,20})$/i';

    public const int MAXIMO_IMAGEN_KB = 8 * 1024;

    public const int MAXIMO_VIDEO_KB = 50 * 1024;

    /**
     * @return list<string>
     */
    public static function textoPlano(int $maximo, bool $requerido = false): array
    {
        return [$requerido ? 'required' : 'nullable', 'string', 'max:'.$maximo, 'not_regex:'.self::PATRON_HTML];
    }

    /**
     * @return list<string>
     */
    public static function slug(int $maximo, bool $requerido = false): array
    {
        return [$requerido ? 'required' : 'nullable', 'string', 'max:'.$maximo, 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'];
    }

    /**
     * @return list<string>
     */
    public static function enlace(bool $requerido = false): array
    {
        return [$requerido ? 'required' : 'nullable', 'string', 'max:255', 'regex:'.self::PATRON_ENLACE];
    }

    /**
     * Imagen JPG, PNG o WebP; se valida extensión y tipo MIME real del contenido.
     *
     * @return list<string|File>
     */
    public static function imagen(bool $requerida = false): array
    {
        return [
            $requerida ? 'required' : 'nullable',
            File::types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAXIMO_IMAGEN_KB),
            'mimetypes:image/jpeg,image/png,image/webp',
            'dimensions:min_width=16,min_height=16,max_width=8000,max_height=8000',
        ];
    }

    /**
     * Video MP4 o WebM.
     *
     * @return list<string|File>
     */
    public static function video(): array
    {
        return [
            'required',
            File::types(['mp4', 'webm'])->max(self::MAXIMO_VIDEO_KB),
            'mimetypes:video/mp4,video/webm',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'not_regex' => 'El campo :attribute no admite HTML; usa texto plano.',
            'slug.regex' => 'Usa solo minúsculas, números y guiones.',
            'url.regex' => 'Usa una ruta interna (/catalogo), un enlace https, mailto: o tel:.',
        ];
    }
}
