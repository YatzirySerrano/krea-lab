<?php

namespace App\Http\Requests\Admin\Compras;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Orden de compra en borrador. Los costos unitarios se capturan en pesos y se convierten a centavos por
 * unidad; los importes los calcula `GestionarOrdenesCompra` en el servidor.
 */
class GuardarOrdenCompraRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('compras.ordenes.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $lineas = $this->input('lineas');

        if (is_array($lineas)) {
            $this->merge(['lineas' => array_map(function (mixed $linea): mixed {
                if (is_array($linea) && ($linea['impuesto_id'] ?? null) === '') {
                    $linea['impuesto_id'] = null;
                }

                return $linea;
            }, $lineas)]);
        }

        foreach (['fecha_esperada', 'notas'] as $campo) {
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
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')->where('activo', true)->whereNull('deleted_at')],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'fecha_emision' => ['required', 'date_format:Y-m-d'],
            'fecha_esperada' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_emision'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'lineas' => ['required', 'array', 'min:1', 'max:200'],
            'lineas.*.articulo_inventario_id' => ['required', 'integer', 'distinct', Rule::exists('articulos_inventario', 'id')->where('activo', true)],
            'lineas.*.descripcion' => ['nullable', 'string', 'max:200'],
            'lineas.*.cantidad' => $this->reglasCantidadPositiva(),
            'lineas.*.costo_unitario' => ['required', ...$this->reglasCostoEnPesos()],
            'lineas.*.impuesto_id' => ['nullable', 'integer', Rule::exists('impuestos', 'id')->where('activo', true)],
        ];
    }

    /**
     * Datos para `GestionarOrdenesCompra`, con costos en centavos por unidad.
     *
     * @return array{proveedor_id: int, almacen_id: int, fecha_emision: string, fecha_esperada: string|null, notas: string|null, lineas: list<array{articulo_inventario_id: int, descripcion: string|null, cantidad: string, costo_unitario: string, impuesto_id: int|null}>}
     */
    public function datosOrden(): array
    {
        /** @var list<array{articulo_inventario_id: int|string, descripcion?: string|null, cantidad: string|int|float, costo_unitario: string|int|float, impuesto_id?: int|string|null}> $lineas */
        $lineas = $this->validated('lineas');

        return [
            'proveedor_id' => $this->integer('proveedor_id'),
            'almacen_id' => $this->integer('almacen_id'),
            'fecha_emision' => $this->string('fecha_emision')->toString(),
            'fecha_esperada' => $this->filled('fecha_esperada') ? $this->string('fecha_esperada')->toString() : null,
            'notas' => $this->filled('notas') ? $this->string('notas')->trim()->toString() : null,
            'lineas' => array_map(fn (array $linea): array => [
                'articulo_inventario_id' => (int) $linea['articulo_inventario_id'],
                'descripcion' => isset($linea['descripcion']) && trim($linea['descripcion']) !== '' ? trim($linea['descripcion']) : null,
                'cantidad' => (string) $linea['cantidad'],
                'costo_unitario' => $this->pesosACentavosPorUnidad((string) $linea['costo_unitario']),
                'impuesto_id' => isset($linea['impuesto_id']) ? (int) $linea['impuesto_id'] : null,
            ], $lineas),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'proveedor_id' => 'proveedor',
            'almacen_id' => 'almacén',
            'fecha_emision' => 'fecha de emisión',
            'fecha_esperada' => 'fecha esperada',
            'lineas' => 'líneas',
            'lineas.*.articulo_inventario_id' => 'artículo',
            'lineas.*.descripcion' => 'descripción',
            'lineas.*.cantidad' => 'cantidad',
            'lineas.*.costo_unitario' => 'costo unitario',
            'lineas.*.impuesto_id' => 'impuesto',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lineas.required' => 'Agrega al menos una línea.',
            'lineas.*.articulo_inventario_id.distinct' => 'El artículo está repetido; ajusta la cantidad en una sola línea.',
        ];
    }
}
