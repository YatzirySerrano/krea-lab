<?php

namespace App\Http\Requests\Admin\Produccion;

use App\Models\Receta;
use App\Models\VarianteProducto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta de receta: una receta activa por producto (general) o por variante.
 */
class GuardarRecetaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('produccion.recetas.editar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('variante_producto_id') === '') {
            $this->merge(['variante_producto_id' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->whereNull('deleted_at')],
            'variante_producto_id' => ['nullable', 'integer', Rule::exists('variantes_producto', 'id')->whereNull('deleted_at')],
            'nombre' => ['required', 'string', 'max:160'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $producto = (int) $this->input('producto_id');
            $variante = $this->input('variante_producto_id');

            if ($variante !== null && ! VarianteProducto::query()->whereKey($variante)->where('producto_id', $producto)->exists()) {
                $validator->errors()->add('variante_producto_id', 'La variante no pertenece al producto.');

                return;
            }

            $duplicada = Receta::query()
                ->where('activo', true)
                ->where('producto_id', $producto)
                ->when($variante === null, fn ($q) => $q->whereNull('variante_producto_id'), fn ($q) => $q->where('variante_producto_id', $variante))
                ->exists();

            if ($duplicada) {
                $validator->errors()->add('producto_id', 'Ya existe una receta activa para este producto o variante.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['producto_id' => 'producto', 'variante_producto_id' => 'variante'];
    }
}
