<?php

namespace App\Http\Requests\Admin\Maquinaria;

use App\Enums\TipoMantenimiento;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProgramarMantenimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maquinaria.mantenimientos.registrar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['descripcion', 'programado_para', 'plan_mantenimiento_id', 'proveedor_servicio', 'notas', 'alerta_id'] as $campo) {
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
            'tipo' => ['required', Rule::enum(TipoMantenimiento::class)],
            'titulo' => ['required', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'programado_para' => ['nullable', 'date_format:Y-m-d'],
            'plan_mantenimiento_id' => ['nullable', 'integer'],
            'proveedor_servicio' => ['nullable', 'string', 'max:160'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'alerta_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['titulo' => 'título', 'programado_para' => 'fecha programada', 'proveedor_servicio' => 'proveedor del servicio'];
    }
}
