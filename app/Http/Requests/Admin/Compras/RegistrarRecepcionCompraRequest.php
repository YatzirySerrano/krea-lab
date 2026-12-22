<?php

namespace App\Http\Requests\Admin\Compras;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Models\LineaOrdenCompra;
use App\Models\OrdenCompra;
use App\Models\UbicacionAlmacen;
use App\Support\Decimal;
use App\Support\Permisos\VisibilidadPreciosCompra;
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
            'lineas.*.ubicacion_almacen_id' => ['nullable', 'integer', Rule::exists(UbicacionAlmacen::class, 'id')->where('almacen_id', $this->integer('almacen_id'))->where('activo', true)],
            'lineas.*.lote_codigo' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'lineas.*.lote_fecha_fabricacion' => ['nullable', 'date_format:Y-m-d'],
            'lineas.*.lote_fecha_caducidad' => ['nullable', 'date_format:Y-m-d'],
            // Sin permiso de precios el costo no se captura: se toma el de la línea de la orden.
            'lineas.*.costo_unitario' => VisibilidadPreciosCompra::preciosOrden($this->user())
                ? ['required', ...$this->reglasCostoEnPesos()]
                : ['prohibited'],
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
     * @return list<array{linea_orden_compra_id: int, cantidad: string, costo_unitario: string, ubicacion_almacen_id: int|null, lote_codigo: string|null, lote_fecha_fabricacion: string|null, lote_fecha_caducidad: string|null}>
     */
    public function lineasRecepcion(): array
    {
        /** @var list<array{linea_orden_compra_id: int|string, cantidad: string|int|float, costo_unitario?: string|int|float, ubicacion_almacen_id?: int|string|null, lote_codigo?: string|null, lote_fecha_fabricacion?: string|null, lote_fecha_caducidad?: string|null}> $lineas */
        $lineas = $this->validated('lineas');

        $capturaCosto = VisibilidadPreciosCompra::preciosOrden($this->user());
        $costosOrden = $capturaCosto ? collect() : LineaOrdenCompra::query()
            ->whereIn('id', array_map(fn (array $linea): int => (int) $linea['linea_orden_compra_id'], $lineas))
            ->pluck('costo_unitario', 'id');

        return array_map(fn (array $linea): array => [
            'linea_orden_compra_id' => (int) $linea['linea_orden_compra_id'],
            'cantidad' => (string) $linea['cantidad'],
            'costo_unitario' => $capturaCosto
                ? $this->pesosACentavosPorUnidad((string) ($linea['costo_unitario'] ?? ''))
                : (string) $costosOrden->get((int) $linea['linea_orden_compra_id']),
            'ubicacion_almacen_id' => isset($linea['ubicacion_almacen_id']) && $linea['ubicacion_almacen_id'] !== '' ? (int) $linea['ubicacion_almacen_id'] : null,
            'lote_codigo' => isset($linea['lote_codigo']) && trim($linea['lote_codigo']) !== '' ? trim($linea['lote_codigo']) : null,
            'lote_fecha_fabricacion' => $linea['lote_fecha_fabricacion'] ?? null,
            'lote_fecha_caducidad' => $linea['lote_fecha_caducidad'] ?? null,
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
