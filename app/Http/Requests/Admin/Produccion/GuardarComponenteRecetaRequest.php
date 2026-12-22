<?php

namespace App\Http\Requests\Admin\Produccion;

use App\Enums\TipoComponenteReceta;
use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Componente de receta: cantidad por unidad producida (DECIMAL 14,4) y merma % opcional (DECIMAL 9,6).
 */
class GuardarComponenteRecetaRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('produccion.recetas.editar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['merma_porcentaje', 'notas'] as $campo) {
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
            'tipo' => ['required', Rule::enum(TipoComponenteReceta::class)],
            'articulo_inventario_id' => ['required', 'integer', Rule::exists('articulos_inventario', 'id')->where('activo', true)],
            'cantidad' => $this->reglasCantidadPositiva(),
            'unidad_medida_id' => ['required', 'integer', Rule::exists('unidades_medida', 'id')],
            'merma_porcentaje' => ['nullable', 'numeric', 'decimal:0,6', 'min:0', 'max:500'],
            'notas' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{tipo: string, articulo_inventario_id: int, cantidad: string, unidad_medida_id: int, merma_porcentaje: string|null, notas: string|null}
     */
    public function datos(): array
    {
        $merma = $this->validated('merma_porcentaje');
        $notas = $this->validated('notas');

        return [
            'tipo' => (string) $this->validated('tipo'),
            'articulo_inventario_id' => (int) $this->validated('articulo_inventario_id'),
            'cantidad' => Decimal::normalizar((string) $this->validated('cantidad')),
            'unidad_medida_id' => (int) $this->validated('unidad_medida_id'),
            'merma_porcentaje' => is_numeric($merma) ? Decimal::normalizar((string) $merma, Decimal::ESCALA_COSTO) : null,
            'notas' => is_string($notas) ? $notas : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['articulo_inventario_id' => 'artículo', 'unidad_medida_id' => 'unidad', 'merma_porcentaje' => 'merma'];
    }
}
