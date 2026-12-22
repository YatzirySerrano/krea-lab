<?php

namespace App\Http\Requests\Admin\Inventario;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Models\Material;
use App\Models\UnidadMedida;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarMaterialRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('inventario.materiales.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => mb_strtoupper(trim($this->input('sku')))]);
        }

        foreach (['stock_minimo', 'stock_maximo', 'categoria_material_id', 'marca', 'color', 'descripcion'] as $campo) {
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
        $material = $this->route('material');
        $unidadActual = $material instanceof Material ? $material->articulo?->unidad_medida_id : null;

        return [
            'nombre' => ['required', 'string', 'max:150'],
            'sku' => [
                'required', 'string', 'max:60', 'regex:/^[A-Z0-9._\/-]+$/',
                Rule::unique(Material::class, 'sku')->ignore($material instanceof Material ? $material->getKey() : null),
            ],
            'categoria_material_id' => ['nullable', 'integer', Rule::exists('categorias_materiales', 'id')->where('activo', true)],
            'marca' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:60'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'unidad_medida_id' => [
                'required', 'integer',
                Rule::exists(UnidadMedida::class, 'id')->where(fn ($q) => $unidadActual === null
                    ? $q->where('activo', true)
                    : $q->where(fn ($w) => $w->where('activo', true)->orWhere('id', $unidadActual))),
            ],
            'stock_minimo' => ['nullable', ...$this->reglasCantidadNoNegativa()],
            'stock_maximo' => ['nullable', ...$this->reglasCantidadNoNegativa(), 'gte:stock_minimo'],
            'permite_negativo' => ['boolean'],
            'controla_lotes' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'categoria_material_id' => 'categoría',
            'unidad_medida_id' => 'unidad de medida',
            'stock_minimo' => 'stock mínimo',
            'stock_maximo' => 'stock máximo',
            'descripcion' => 'descripción',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['sku.regex' => 'El SKU solo admite letras, números y los signos . _ - /.'];
    }
}
