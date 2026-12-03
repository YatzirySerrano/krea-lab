<?php

namespace App\Http\Requests\Admin\Compras;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Artículo que surte un proveedor. El costo de referencia se captura en pesos por unidad.
 */
class GuardarArticuloProveedorRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('compras.proveedores.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['sku_proveedor', 'costo_referencia', 'dias_entrega'] as $campo) {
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
            'articulo_inventario_id' => ['required', 'integer', Rule::exists('articulos_inventario', 'id')],
            'sku_proveedor' => ['nullable', 'string', 'max:80'],
            'costo_referencia' => ['nullable', ...$this->reglasCostoEnPesos()],
            'dias_entrega' => ['nullable', 'integer', 'min:0', 'max:365'],
            'es_preferido' => ['boolean'],
        ];
    }

    /**
     * @return array{sku_proveedor: string|null, costo_referencia: string|null, dias_entrega: int|null, es_preferido: bool}
     */
    public function datosPivote(): array
    {
        $costo = $this->validated('costo_referencia');
        $dias = $this->validated('dias_entrega');
        $sku = $this->validated('sku_proveedor');

        return [
            'sku_proveedor' => is_string($sku) ? trim($sku) : null,
            'costo_referencia' => is_numeric($costo) ? $this->pesosACentavosPorUnidad((string) $costo) : null,
            'dias_entrega' => is_numeric($dias) ? (int) $dias : null,
            'es_preferido' => $this->boolean('es_preferido'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'articulo_inventario_id' => 'artículo',
            'sku_proveedor' => 'SKU del proveedor',
            'costo_referencia' => 'costo de referencia',
            'dias_entrega' => 'días de entrega',
        ];
    }
}
