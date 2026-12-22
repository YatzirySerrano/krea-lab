<?php

namespace App\Http\Requests\Admin\Comercial;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\CrearNotaCredito;
use App\Enums\MotivoNotaCredito;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Venta;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Nota de crédito interna sobre una venta. Devolución: cantidades por línea; bonificación: importe con impuesto.
 * La pertenencia de cada línea a la venta la valida `CrearNotaCredito`.
 *
 * @phpstan-import-type LineaNota from CrearNotaCredito
 */
class CrearNotaCreditoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $venta = $this->route('venta');

        return $venta instanceof Venta && ($this->user()?->can('crearNotaCredito', $venta) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', Rule::enum(MotivoNotaCredito::class)],
            'descripcion' => ['required', 'string', 'min:3', 'max:500'],
            'lineas' => ['required', 'array', 'min:1'],
            'lineas.*.linea_venta_id' => ['required', 'integer'],
            'lineas.*.cantidad' => ['nullable', 'numeric', 'decimal:0,4', 'min:0'],
            'lineas.*.importe' => $this->reglasPesos(false),
            'lineas.*.revendible' => ['boolean'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    public function motivo(): MotivoNotaCredito
    {
        return MotivoNotaCredito::from($this->string('motivo')->toString());
    }

    /**
     * @return list<LineaNota>
     */
    public function lineas(): array
    {
        $devolucion = $this->motivo() === MotivoNotaCredito::Devolucion;
        $lineas = [];

        foreach ((array) $this->validated('lineas') as $linea) {
            $cantidad = (string) ($linea['cantidad'] ?? '');
            $importe = Importe::aCentavosOpcional($linea['importe'] ?? null);

            if (($devolucion && ($cantidad === '' || ! Decimal::esPositivo(Decimal::normalizar($cantidad)))) || (! $devolucion && ! $importe)) {
                continue;
            }

            $lineas[] = [
                'linea_venta_id' => (int) $linea['linea_venta_id'],
                'cantidad' => $devolucion ? $cantidad : null,
                'total_centavos' => $devolucion ? null : $importe,
                'revendible' => (bool) ($linea['revendible'] ?? true),
            ];
        }

        return $lineas;
    }
}
