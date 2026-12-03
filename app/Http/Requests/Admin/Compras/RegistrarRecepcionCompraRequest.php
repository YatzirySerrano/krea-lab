<?php

namespace App\Http\Requests\Admin\Compras;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Models\LineaOrdenCompra;
use App\Models\OrdenCompra;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Recepción de mercancía de una orden. Valida contra lo pendiente con el índice de la línea del formulario
 * (la acción vuelve a validarlo con bloqueo). El costo real se captura en pesos por unidad.
 */
class RegistrarRecepcionCompraRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('compras.recepciones.registrar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $orden = $this->route('orden');

        return [
            'clave_idempotencia' => ['required', 'uuid'],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'lineas' => ['required', 'array', 'min:1'],
            'lineas.*.linea_orden_compra_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('lineas_orden_compra', 'id')->where('orden_compra_id', $orden instanceof OrdenCompra ? $orden->id : 0),
            ],
            'lineas.*.cantidad' => ['required', ...$this->reglasCantidadNoNegativa()],
            'lineas.*.costo_unitario' => ['required', ...$this->reglasCostoEnPesos()],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $orden = $this->route('orden');

            if ($validator->errors()->isNotEmpty() || ! $orden instanceof OrdenCompra) {
                return;
            }

            /** @var list<array{linea_orden_compra_id: int|string, cantidad: string|int|float}> $lineas */
            $lineas = $this->input('lineas', []);
            $pendientes = $orden->lineas()->get()->keyBy('id');
            $hayCantidad = false;

            foreach ($lineas as $indice => $linea) {
                $cantidad = Decimal::normalizar((string) $linea['cantidad']);
                /** @var LineaOrdenCompra|null $lineaOrden */
                $lineaOrden = $pendientes->get((int) $linea['linea_orden_compra_id']);

                if ($lineaOrden === null || ! Decimal::esPositivo($cantidad)) {
                    continue;
                }

                $hayCantidad = true;
                $pendiente = Decimal::restar(Decimal::normalizar($lineaOrden->cantidad), Decimal::normalizar($lineaOrden->cantidad_recibida));

                if (Decimal::comparar($cantidad, $pendiente) > 0) {
                    $validator->errors()->add("lineas.{$indice}.cantidad", "No puedes recibir más de lo pendiente ({$pendiente}).");
                }
            }

            if (! $hayCantidad) {
                $validator->errors()->add('lineas', 'Indica al menos una cantidad recibida.');
            }
        }];
    }

    /**
     * Líneas para `RegistrarRecepcionCompra`, con costos en centavos por unidad.
     *
     * @return list<array{linea_orden_compra_id: int, cantidad: string, costo_unitario: string}>
     */
    public function lineasRecepcion(): array
    {
        /** @var list<array{linea_orden_compra_id: int|string, cantidad: string|int|float, costo_unitario: string|int|float}> $lineas */
        $lineas = $this->validated('lineas');

        return array_map(fn (array $linea): array => [
            'linea_orden_compra_id' => (int) $linea['linea_orden_compra_id'],
            'cantidad' => (string) $linea['cantidad'],
            'costo_unitario' => $this->pesosACentavosPorUnidad((string) $linea['costo_unitario']),
        ], $lineas);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'almacen_id' => 'almacén',
            'lineas.*.cantidad' => 'cantidad recibida',
            'lineas.*.costo_unitario' => 'costo unitario',
        ];
    }
}
