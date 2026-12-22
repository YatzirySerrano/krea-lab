<?php

namespace App\Http\Requests\Admin\Personal;

use App\Actions\Personal\GestionarArchivosPersonal;
use App\Enums\TipoDocumentoEmpleado;
use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Documento del expediente: PDF o imagen (JPG/PNG/WebP) de hasta 10 MB. Se valida extensión y tipo MIME real.
 */
class SubirDocumentoEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $empleado = $this->route('empleado');

        return $empleado instanceof Empleado && ($this->user()?->can('gestionarDocumentos', $empleado) ?? false);
    }

    /**
     * @return list<string>
     */
    public static function reglasArchivo(bool $requerido): array
    {
        return [
            $requerido ? 'required' : 'nullable',
            'file',
            'extensions:'.implode(',', GestionarArchivosPersonal::EXTENSIONES),
            'mimes:'.implode(',', GestionarArchivosPersonal::EXTENSIONES),
            'max:'.GestionarArchivosPersonal::TAMANO_MAXIMO_KB,
        ];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'archivo' => self::reglasArchivo(true),
            'tipo' => ['required', Rule::enum(TipoDocumentoEmpleado::class)],
            'titulo' => ['required', 'string', 'max:160'],
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function archivo(): UploadedFile
    {
        $archivo = $this->file('archivo');
        assert($archivo instanceof UploadedFile);

        return $archivo;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archivo.extensions' => 'Solo se aceptan archivos PDF, JPG, PNG o WebP.',
            'archivo.mimes' => 'El contenido del archivo no corresponde a un PDF o imagen permitidos.',
            'archivo.max' => 'El archivo no debe pesar más de 10 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['titulo' => 'título'];
    }
}
