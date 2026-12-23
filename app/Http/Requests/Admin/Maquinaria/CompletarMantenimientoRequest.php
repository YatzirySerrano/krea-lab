<?php

namespace App\Http\Requests\Admin\Maquinaria;

use App\Models\CategoriaFinanciera;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cierre de un mantenimiento. Costos capturados en pesos, guardados en centavos. Opcionalmente genera la cuenta
 * por pagar del costo de servicio (las refacciones siguen siendo informativas).
 */
class CompletarMantenimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maquinaria.mantenimientos.registrar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach ($this->all() as $campo => $valor) {
            if ($valor === '') {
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
            'costo_refacciones' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'costo_servicio' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'proveedor_servicio' => ['nullable', 'string', 'max:160'],
            'refacciones_usadas' => ['nullable', 'string', 'max:2000'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'horometro_horas' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999999'],
            'cuenta_por_pagar' => ['nullable', 'boolean'],
            'categoria_financiera_id' => ['nullable', 'required_if_accepted:cuenta_por_pagar', 'integer', Rule::exists('categorias_financieras', 'id')->where('activa', true)],
            'impuesto' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Datos de la cuenta por pagar del costo de servicio, si se pidió (requiere `finanzas.gastos.registrar`).
     *
     * @return array{categoria: CategoriaFinanciera, impuesto_centavos: int, fecha_vencimiento: string|null}|null
     */
    public function cuentaPorPagar(): ?array
    {
        if (! $this->boolean('cuenta_por_pagar')) {
            return null;
        }

        $fecha = $this->validated('fecha_vencimiento');

        return [
            'categoria' => CategoriaFinanciera::query()->findOrFail((int) $this->validated('categoria_financiera_id')),
            'impuesto_centavos' => $this->centavos($this->validated('impuesto')) ?? 0,
            'fecha_vencimiento' => is_string($fecha) ? $fecha : null,
        ];
    }

    /**
     * @return array{costo_refacciones_centavos: int|null, costo_servicio_centavos: int|null, proveedor_servicio: string|null, refacciones_usadas: string|null, notas: string|null, horometro_horas: string|null}
     */
    public function datos(): array
    {
        $horometro = $this->validated('horometro_horas');

        return [
            'costo_refacciones_centavos' => $this->centavos($this->validated('costo_refacciones')),
            'costo_servicio_centavos' => $this->centavos($this->validated('costo_servicio')),
            'proveedor_servicio' => $this->texto('proveedor_servicio'),
            'refacciones_usadas' => $this->texto('refacciones_usadas'),
            'notas' => $this->texto('notas'),
            'horometro_horas' => is_numeric($horometro) ? Decimal::normalizar((string) $horometro) : null,
        ];
    }

    private function texto(string $campo): ?string
    {
        $valor = $this->validated($campo);

        return is_string($valor) ? $valor : null;
    }

    private function centavos(mixed $pesos): ?int
    {
        return is_numeric($pesos) ? Decimal::redondearEntero(Decimal::multiplicar(Decimal::normalizar((string) $pesos, 2), '100', 2)) : null;
    }
}
