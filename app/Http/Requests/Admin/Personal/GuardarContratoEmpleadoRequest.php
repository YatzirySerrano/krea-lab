<?php

namespace App\Http\Requests\Admin\Personal;

use App\Enums\TipoContratoEmpleado;
use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Contrato del empleado. Adjuntar el archivo firmado exige además permiso para gestionar documentos.
 */
class GuardarContratoEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $empleado = $this->route('empleado');

        if (! $empleado instanceof Empleado || ! ($this->user()?->can('gestionarContratos', $empleado) ?? false)) {
            return false;
        }

        return ! $this->hasFile('archivo') || $this->user()->can('gestionarDocumentos', $empleado);
    }

    protected function prepareForValidation(): void
    {
        foreach (['fecha_fin', 'notas'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoContratoEmpleado::class)],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio'],
            'notas' => ['nullable', 'string', 'max:1000'],
            'archivo' => SubirDocumentoEmpleadoRequest::reglasArchivo(false),
        ];
    }

    /**
     * @return array{tipo: string, fecha_inicio: string, fecha_fin: string|null, notas: string|null}
     */
    public function datos(): array
    {
        /** @var array{tipo: string, fecha_inicio: string, fecha_fin?: string|null, notas?: string|null} $datos */
        $datos = $this->safe()->only(['tipo', 'fecha_inicio', 'fecha_fin', 'notas']);

        return ['tipo' => $datos['tipo'], 'fecha_inicio' => $datos['fecha_inicio'], 'fecha_fin' => $datos['fecha_fin'] ?? null, 'notas' => $datos['notas'] ?? null];
    }

    public function archivo(): ?UploadedFile
    {
        $archivo = $this->file('archivo');

        return $archivo instanceof UploadedFile ? $archivo : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return (new SubirDocumentoEmpleadoRequest)->messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['fecha_inicio' => 'fecha de inicio', 'fecha_fin' => 'fecha de término'];
    }
}
