<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Actions\Catalogo\Importe;
use App\Models\VarianteProducto;
use App\Rules\CodigoBarras;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta o edición manual de una variante. Precios requieren `editar_precios`; costo estimado requiere `consultar_costos`.
 */
class GuardarVarianteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.productos.editar') ?? false;
    }

    /**
     * Los SKU se guardan en mayúsculas y el código de barras sin espacios ni guiones; se normalizan antes de validar
     * su unicidad.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }

        if (is_string($this->input('codigo_barras'))) {
            $this->merge(['codigo_barras' => CodigoBarras::normalizar($this->input('codigo_barras'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $variante = $this->route('variante');
        $sinPrecios = fn (): bool => ! $this->puedeEditarPrecios();
        $medida = ['nullable', 'decimal:0,2', 'min:0', 'max:99999999'];

        return [
            'nombre' => ['nullable', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', Rule::unique('variantes_producto', 'sku')->ignore($variante instanceof VarianteProducto ? $variante->id : null)],
            // La unicidad incluye variantes eliminadas (el índice único de la BD también las cuenta).
            'codigo_barras' => ['nullable', 'string', 'max:14', new CodigoBarras, Rule::unique('variantes_producto', 'codigo_barras')->ignore($variante instanceof VarianteProducto ? $variante->id : null)],
            'precio' => [Rule::prohibitedIf($sinPrecios), ...ReglasCatalogo::pesos()],
            'precio_comparacion' => [Rule::prohibitedIf($sinPrecios), ...ReglasCatalogo::pesos()],
            'costo_estimado' => [Rule::prohibitedIf(fn (): bool => ! $this->puedeConsultarCostos()), ...ReglasCatalogo::pesos()],
            'peso_gramos' => $medida,
            'largo_mm' => $medida,
            'ancho_mm' => $medida,
            'alto_mm' => $medida,
            'activo' => ['boolean'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'es_predeterminada' => ['boolean'],
            'controla_inventario' => ['boolean'],
            'valores' => ['sometimes', 'array', 'max:20'],
            'valores.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * Solo incluye los campos presentes; precio y costo únicamente si el usuario puede modificarlos.
     *
     * @return array{nombre?: string|null, sku?: string|null, codigo_barras?: string|null, precio_centavos?: int, precio_comparacion_centavos?: int|null, costo_estimado_centavos?: int|null, peso_gramos?: string|null, largo_mm?: string|null, ancho_mm?: string|null, alto_mm?: string|null, activo?: bool, orden?: int, es_predeterminada?: bool, controla_inventario?: bool, valores?: list<int>}
     */
    public function datos(): array
    {
        $datos = [];

        if ($this->exists('nombre')) {
            $datos['nombre'] = $this->filled('nombre') ? $this->string('nombre')->trim()->toString() : null;
        }

        if ($this->filled('sku')) {
            $datos['sku'] = $this->string('sku')->upper()->toString();
        }

        if ($this->exists('codigo_barras')) {
            $datos['codigo_barras'] = $this->filled('codigo_barras') ? $this->string('codigo_barras')->toString() : null;
        }

        if ($this->puedeEditarPrecios()) {
            if ($this->filled('precio')) {
                $datos['precio_centavos'] = Importe::aCentavos($this->string('precio')->toString());
            }

            if ($this->exists('precio_comparacion')) {
                $datos['precio_comparacion_centavos'] = Importe::aCentavosOpcional($this->input('precio_comparacion'));
            }
        }

        if ($this->puedeConsultarCostos() && $this->exists('costo_estimado')) {
            $datos['costo_estimado_centavos'] = Importe::aCentavosOpcional($this->input('costo_estimado'));
        }

        foreach (['peso_gramos', 'largo_mm', 'ancho_mm', 'alto_mm'] as $medida) {
            if ($this->exists($medida)) {
                $datos[$medida] = $this->filled($medida) ? (string) $this->input($medida) : null;
            }
        }

        foreach (['activo', 'es_predeterminada', 'controla_inventario'] as $bandera) {
            if ($this->exists($bandera)) {
                $datos[$bandera] = $this->boolean($bandera);
            }
        }

        if ($this->exists('orden')) {
            $datos['orden'] = $this->integer('orden');
        }

        if ($this->exists('valores')) {
            $datos['valores'] = array_values(array_map('intval', (array) $this->input('valores', [])));
        }

        return $datos;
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
            'precio.prohibited' => 'No tienes permiso para modificar precios.',
            'precio_comparacion.prohibited' => 'No tienes permiso para modificar precios.',
            'costo_estimado.prohibited' => 'No tienes permiso para modificar costos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'codigo_barras' => 'código de barras',
            'precio_comparacion' => 'precio de comparación',
            'costo_estimado' => 'costo estimado',
            'peso_gramos' => 'peso',
            'largo_mm' => 'largo',
            'ancho_mm' => 'ancho',
            'alto_mm' => 'alto',
        ];
    }
}
