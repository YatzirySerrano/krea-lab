<?php

namespace App\Http\Requests\Admin\Produccion;

use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Orden de producción para stock (las de pedido se crean desde la línea). La receta y el costo se congelan al planificar.
 */
class CrearOrdenProduccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('produccion.ordenes.planificar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'variante_producto_id' => ['required', 'integer', Rule::exists('variantes_producto', 'id')],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'],
            'prioridad' => ['nullable', 'integer', 'between:1,3'],
            'fecha_compromiso' => ['nullable', 'date_format:Y-m-d'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function cantidad(): string
    {
        return Decimal::normalizar((string) $this->validated('cantidad'));
    }

    /**
     * @return array{prioridad: int|null, fecha_compromiso: string|null, notas: string|null}
     */
    public function datos(): array
    {
        $prioridad = $this->validated('prioridad');
        $fecha = $this->validated('fecha_compromiso');
        $notas = $this->validated('notas');

        return [
            'prioridad' => is_numeric($prioridad) ? (int) $prioridad : null,
            'fecha_compromiso' => is_string($fecha) ? $fecha : null,
            'notas' => is_string($notas) ? $notas : null,
        ];
    }
}
