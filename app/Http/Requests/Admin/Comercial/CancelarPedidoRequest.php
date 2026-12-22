<?php

namespace App\Http\Requests\Admin\Comercial;

use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Impuesto;
use App\Models\Pedido;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancelación con motivo. El cargo por cancelación (opcional, con impuesto incluido) se reconoce como venta
 * explícita `cargo_cancelacion` (FINANCIAL_RULES §4).
 */
class CancelarPedidoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $pedido = $this->route('pedido');

        return $pedido instanceof Pedido && ($this->user()?->can('cancelar', $pedido) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'cargo' => $this->reglasPesos(false),
            'impuesto_id' => ['nullable', 'integer', Rule::exists('impuestos', 'id')->where('activo', true)],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    /**
     * @return array{total_centavos: int, impuesto: Impuesto|null}|null
     */
    public function cargo(): ?array
    {
        $total = $this->centavosOpcional('cargo');

        return $total === null || $total === 0 ? null : [
            'total_centavos' => $total,
            'impuesto' => $this->filled('impuesto_id') ? Impuesto::query()->find($this->integer('impuesto_id')) : null,
        ];
    }
}
