<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Actions\Catalogo\Importe;
use App\Enums\TipoProducto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta de producto con su variante predeterminada. Precio y costo solo con sus permisos.
 */
class CrearProductoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.productos.crear') ?? false;
    }

    /**
     * Los SKU se guardan en mayúsculas; se normalizan antes de validar su unicidad.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:160'],
            'tipo' => ['required', Rule::enum(TipoProducto::class)],
            'categoria_producto_id' => ['nullable', 'integer', Rule::exists('categorias_productos', 'id')->whereNull('deleted_at')],
            'sku' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', Rule::unique('variantes_producto', 'sku')],
            'precio' => [Rule::prohibitedIf(fn (): bool => ! $this->puedeEditarPrecios()), ...ReglasCatalogo::pesos()],
            'costo_estimado' => [Rule::prohibitedIf(fn (): bool => ! $this->puedeConsultarCostos()), ...ReglasCatalogo::pesos()],
        ];
    }

    /**
     * @return array{nombre: string, tipo: TipoProducto, categoria_producto_id: int|null, sku: string|null, precio_centavos: int, costo_estimado_centavos: int|null}
     */
    public function datos(): array
    {
        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'tipo' => $this->enum('tipo', TipoProducto::class) ?? TipoProducto::Terminado,
            'categoria_producto_id' => $this->filled('categoria_producto_id') ? $this->integer('categoria_producto_id') : null,
            'sku' => $this->filled('sku') ? $this->string('sku')->upper()->toString() : null,
            'precio_centavos' => $this->puedeEditarPrecios() ? (Importe::aCentavosOpcional($this->input('precio')) ?? 0) : 0,
            'costo_estimado_centavos' => $this->puedeConsultarCostos() ? Importe::aCentavosOpcional($this->input('costo_estimado')) : null,
        ];
    }

    private function puedeEditarPrecios(): bool
    {
        return $this->user()?->can('catalogo.productos.editar_precios') ?? false;
    }

    private function puedeConsultarCostos(): bool
    {
        return $this->user()?->can('catalogo.productos.consultar_costos') ?? false;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ReglasCatalogo::mensajes(),
            'sku.regex' => 'El SKU admite letras, números, punto, guion y guion bajo.',
            'precio.prohibited' => 'No tienes permiso para capturar precios.',
            'costo_estimado.prohibited' => 'No tienes permiso para capturar costos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['categoria_producto_id' => 'categoría', 'costo_estimado' => 'costo estimado'];
    }
}
