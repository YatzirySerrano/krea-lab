<?php

namespace App\Http\Requests\Admin\Contenido;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

/**
 * Alta en la biblioteca de medios: imagen (JPG/PNG/WebP ≤ 8 MB) o video (MP4/WebM ≤ 50 MB, póster opcional).
 * El tipo MIME se valida sobre el contenido real del archivo, no solo por su extensión.
 */
class SubirMedioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.medios.gestionar') ?? false;
    }

    public function esVideo(): bool
    {
        $archivo = $this->file('archivo');

        return $archivo instanceof UploadedFile && str_starts_with((string) $archivo->getMimeType(), 'video/');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $archivo = $this->esVideo()
            ? ReglasContenido::video()
            : ['required', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(ReglasContenido::MAXIMO_IMAGEN_KB), 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:min_width=16,min_height=16,max_width=8000,max_height=8000'];

        return [
            'archivo' => $archivo,
            'poster' => $this->esVideo() ? ReglasContenido::imagen() : ['prohibited'],
            ...ReglasMetadatosMedio::reglas(),
        ];
    }

    public function archivo(): UploadedFile
    {
        /** @var UploadedFile $archivo */
        $archivo = $this->file('archivo');

        return $archivo;
    }

    public function poster(): ?UploadedFile
    {
        $poster = $this->file('poster');

        return $poster instanceof UploadedFile ? $poster : null;
    }

    /**
     * @return array{texto_alternativo: string|null, es_decorativa: bool, foco_x: int, foco_y: int, credito: string|null, licencia: string|null}
     */
    public function metadatos(): array
    {
        return ReglasMetadatosMedio::datos($this);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ReglasContenido::mensajes(),
            'archivo.mimetypes' => 'Sube una imagen JPG, PNG o WebP, o un video MP4 o WebM.',
            'archivo.max' => 'El archivo supera el tamaño permitido (imágenes 8 MB, videos 50 MB).',
            'poster.prohibited' => 'El póster solo aplica a videos.',
            ...ReglasMetadatosMedio::mensajes(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ReglasMetadatosMedio::atributos();
    }
}
