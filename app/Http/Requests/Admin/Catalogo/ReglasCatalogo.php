<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Actions\Catalogo\Importe;
use Illuminate\Validation\Rules\File;

/**
 * Reglas de validación compartidas por los formularios del catálogo.
 */
final class ReglasCatalogo
{
    /**
     * Texto plano: sin etiquetas HTML. Se presenta siempre escapado y respetando saltos de línea.
     *
     * @return list<string>
     */
    public static function textoPlano(int $maximo, bool $requerido = false): array
    {
        return [$requerido ? 'required' : 'nullable', 'string', 'max:'.$maximo, 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'];
    }

    /**
     * @return list<string>
     */
    public static function slug(int $maximo): array
    {
        return ['nullable', 'string', 'max:'.$maximo, 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'];
    }

    /**
     * Imagen JPG, PNG o WebP de hasta 5 MB; se valida extensión y tipo MIME real del contenido.
     *
     * @return list<string|File>
     */
    public static function imagen(bool $requerida = false): array
    {
        return [
            $requerida ? 'required' : 'nullable',
            File::types(['jpg', 'jpeg', 'png', 'webp'])->max(5 * 1024),
            'mimetypes:image/jpeg,image/png,image/webp',
        ];
    }

    /**
     * Importe en pesos con hasta dos decimales.
     *
     * @return list<string>
     */
    public static function pesos(bool $requerido = false): array
    {
        return [$requerido ? 'required' : 'nullable', 'string', 'regex:'.Importe::PATRON_PESOS];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'not_regex' => 'El campo :attribute no admite HTML; usa texto plano.',
            'slug.regex' => 'Usa solo minúsculas, números y guiones.',
            'regex' => 'Captura :attribute en pesos con hasta dos decimales (p. ej. 150.00).',
        ];
    }
}
