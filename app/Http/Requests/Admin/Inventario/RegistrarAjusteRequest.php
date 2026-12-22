<?php

namespace App\Http\Requests\Admin\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Http\Requests\Admin\Inventario\Concerns\ValidaUbicacionYLote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajuste manual (inventario inicial, ajustes, merma, producto dañado). El motivo es obligatorio y el
 * inventario inicial exige costo unitario en pesos, que se convierte a centavos por unidad.
 */
class RegistrarAjusteRequest extends FormRequest
{
    use ValidaCantidadesEImportes, ValidaUbicacionYLote;

    public function authorize(): bool
    {
        return $this->user()?->can('inventario.movimientos.ajustar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('costo_unitario') === '') {
            $this->merge(['costo_unitario' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tipos = array_map(fn (TipoMovimientoInventario $tipo): string => $tipo->value, TipoMovimientoInventario::ajustesManuales());

        return [
            'clave_idempotencia' => ['required', 'uuid'],
            'tipo' => ['required', 'string', Rule::in($tipos)],
            'articulo_inventario_id' => ['required', 'integer', Rule::exists('articulos_inventario', 'id')->where('activo', true)],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'cantidad' => $this->reglasCantidadPositiva(),
            'costo_unitario' => [
                Rule::requiredIf(fn (): bool => $this->input('tipo') === TipoMovimientoInventario::InventarioInicial->value),
                Rule::prohibitedIf(fn (): bool => $this->input('tipo') !== TipoMovimientoInventario::InventarioInicial->value),
                'nullable', ...$this->reglasCostoEnPesos(),
            ],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            ...$this->reglasUbicacionYLote('almacen_id'),
        ];
    }

    public function tipo(): TipoMovimientoInventario
    {
        return TipoMovimientoInventario::from($this->string('tipo')->toString());
    }

    /**
     * Costo unitario en centavos por unidad (escala 6), o null si el tipo no lo usa.
     */
    public function costoUnitarioCentavos(): ?string
    {
        $costo = $this->validated('costo_unitario');

        return is_numeric($costo) ? $this->pesosACentavosPorUnidad((string) $costo) : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'articulo_inventario_id' => 'artículo',
            'almacen_id' => 'almacén',
            'costo_unitario' => 'costo unitario',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Indica el motivo del ajuste.',
            'costo_unitario.required' => 'El inventario inicial requiere el costo unitario.',
            'costo_unitario.prohibited' => 'Solo el inventario inicial lleva costo unitario; los demás ajustes se valoran al costo promedio vigente.',
        ];
    }
}
