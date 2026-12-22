<?php

namespace App\Http\Requests\Admin\Comercial;

use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Pedido;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Entrega total o parcial. Las cantidades se indexan por id de línea; `EntregarPedido` solo considera líneas del
 * propio pedido (ids ajenos se ignoran) y rechaza entregar más de lo pendiente.
 */
class EntregarPedidoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $pedido = $this->route('pedido');

        return $pedido instanceof Pedido && ($this->user()?->can('entregar', $pedido) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cantidades' => ['required', 'array'],
            'cantidades.*' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:999999'],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function cantidades(): array
    {
        $cantidades = [];

        foreach ((array) $this->validated('cantidades') as $linea => $cantidad) {
            if ($cantidad !== null && $cantidad !== '') {
                $cantidades[(int) $linea] = Decimal::normalizar((string) $cantidad);
            }
        }

        return $cantidades;
    }

    public function fechaVencimiento(): ?CarbonImmutable
    {
        return $this->filled('fecha_vencimiento') ? CarbonImmutable::parse($this->string('fecha_vencimiento')->toString()) : null;
    }
}
