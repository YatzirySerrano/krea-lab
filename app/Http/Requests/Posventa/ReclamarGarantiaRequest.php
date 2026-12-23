<?php

namespace App\Http\Requests\Posventa;

use App\Actions\Posventa\GestionarEvidenciasPosventa;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Reclamación de garantía (portal o ERP). Vigencia y cantidad las valida `GestionarGarantias`; la propiedad de la
 * garantía (portal) o el permiso (ERP) los verifica el controlador.
 */
class ReclamarGarantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'garantia_id' => ['required', 'integer'],
            'cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'descripcion_falla' => ['required', 'string', 'max:1000'],
            'clave_idempotencia' => ['required', 'string', 'uuid'],
            ...GestionarEvidenciasPosventa::reglas(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'descripcion_falla.required' => 'Describe la falla del producto.',
            'clave_idempotencia.*' => 'Recarga la página e intenta de nuevo.',
            'fotos.*.image' => 'Solo se aceptan fotografías (JPG, PNG o WebP).',
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function fotos(): array
    {
        $fotos = $this->file('fotos');

        return is_array($fotos) ? array_values($fotos) : [];
    }
}
