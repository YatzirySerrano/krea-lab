<?php

namespace App\Http\Requests\Admin\Compras;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Solicitud de compra: almacén destino, fecha requerida, justificación y artículos con cantidad (sin precios).
 */
class GuardarSolicitudCompraRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('compras.solicitudes.crear') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'fecha_requerida' => ['nullable', 'date_format:Y-m-d'],
            'justificacion' => ['nullable', 'string', 'max:2000'],
            'lineas' => ['required', 'array', 'min:1', 'max:200'],
            'lineas.*.articulo_inventario_id' => ['required', 'integer', 'distinct', Rule::exists('articulos_inventario', 'id')->where('activo', true)],
            'lineas.*.cantidad' => $this->reglasCantidadPositiva(),
            'lineas.*.notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array{almacen_id: int, fecha_requerida: string|null, justificacion: string|null, lineas: list<array{articulo_inventario_id: int, cantidad: string, notas: string|null}>}
     */
    public function datos(): array
    {
        /** @var list<array{articulo_inventario_id: int|string, cantidad: string|int|float, notas?: string|null}> $lineas */
        $lineas = $this->validated('lineas');
        $justificacion = $this->string('justificacion')->trim()->toString();

        return [
            'almacen_id' => $this->integer('almacen_id'),
            'fecha_requerida' => $this->filled('fecha_requerida') ? $this->string('fecha_requerida')->toString() : null,
            'justificacion' => $justificacion === '' ? null : $justificacion,
            'lineas' => array_map(fn (array $linea): array => [
                'articulo_inventario_id' => (int) $linea['articulo_inventario_id'],
                'cantidad' => (string) $linea['cantidad'],
                'notas' => isset($linea['notas']) && trim($linea['notas']) !== '' ? trim($linea['notas']) : null,
            ], $lineas),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'almacen_id' => 'almacén',
            'fecha_requerida' => 'fecha requerida',
            'justificacion' => 'justificación',
            'lineas.*.articulo_inventario_id' => 'artículo',
            'lineas.*.cantidad' => 'cantidad',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['lineas.*.articulo_inventario_id.distinct' => 'El artículo está repetido en la solicitud.'];
    }
}
