<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Actions\Catalogo\GestionarMultimedia;
use App\Enums\TipoMultimedia;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Imagen (JPG/PNG/WebP ≤ 5 MB), video subido (MP4/WebM ≤ 50 MB) o enlace https de YouTube/Vimeo.
 */
class SubirMultimediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.productos.editar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $esImagen = $this->input('tipo') === TipoMultimedia::Imagen->value;

        return [
            'tipo' => ['required', Rule::enum(TipoMultimedia::class)],
            'archivo' => $esImagen
                ? ReglasCatalogo::imagen(requerida: true)
                : ['nullable', 'required_without:url_externa', 'prohibits:url_externa', File::types(['mp4', 'webm'])->max(50 * 1024), 'mimetypes:video/mp4,video/webm'],
            'url_externa' => [
                Rule::prohibitedIf($esImagen),
                'nullable', 'string', 'max:500', 'url:https',
                function (string $atributo, mixed $valor, Closure $fallar): void {
                    if (is_string($valor) && $valor !== '' && ! GestionarMultimedia::esUrlVideoPermitida($valor)) {
                        $fallar('Solo se aceptan enlaces https de YouTube o Vimeo.');
                    }
                },
            ],
            'texto_alternativo' => ReglasCatalogo::textoPlano(200),
        ];
    }

    public function tipo(): TipoMultimedia
    {
        return $this->enum('tipo', TipoMultimedia::class) ?? TipoMultimedia::Imagen;
    }

    public function archivo(): ?UploadedFile
    {
        $archivo = $this->file('archivo');

        return $archivo instanceof UploadedFile ? $archivo : null;
    }

    public function textoAlternativo(): ?string
    {
        return $this->filled('texto_alternativo') ? $this->string('texto_alternativo')->trim()->toString() : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ReglasCatalogo::mensajes(),
            'archivo.required_without' => 'Sube un video o indica un enlace de YouTube o Vimeo.',
            'archivo.prohibits' => 'Sube un archivo o indica un enlace, no ambos.',
            'url_externa.prohibited' => 'Las imágenes deben subirse como archivo.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['url_externa' => 'enlace del video', 'texto_alternativo' => 'texto alternativo'];
    }
}
