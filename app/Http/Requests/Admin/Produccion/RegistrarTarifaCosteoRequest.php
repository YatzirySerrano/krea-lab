<?php

namespace App\Http\Requests\Admin\Produccion;

use App\Enums\ClaveTarifaCosteo;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Nueva vigencia de tarifa. Las tarifas monetarias se capturan en pesos y se guardan en centavos (DECIMAL 18,6);
 * los porcentajes se guardan tal cual (10 = 10 %). Sin fecha, la vigencia inicia de inmediato; con fecha,
 * al inicio de ese día en la zona comercial.
 */
class RegistrarTarifaCosteoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('produccion.tarifas.editar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['vigente_desde', 'notas'] as $campo) {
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
            'clave' => ['required', Rule::enum(ClaveTarifaCosteo::class)],
            'valor' => ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:999999999'],
            'vigente_desde' => ['nullable', 'date_format:Y-m-d'],
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function clave(): ClaveTarifaCosteo
    {
        return ClaveTarifaCosteo::from((string) $this->validated('clave'));
    }

    /**
     * Valor a guardar: porcentaje tal cual o centavos (= pesos × 100).
     */
    public function valorAlmacenado(): string
    {
        $valor = Decimal::normalizar((string) $this->validated('valor'), Decimal::ESCALA_COSTO);

        return $this->clave()->esPorcentaje() ? $valor : Decimal::multiplicar($valor, '100', Decimal::ESCALA_COSTO);
    }

    public function vigenteDesde(): ?Carbon
    {
        $fecha = $this->validated('vigente_desde');

        if (! is_string($fecha)) {
            return null;
        }

        $inicio = Carbon::createFromFormat('Y-m-d', $fecha, Formato::zonaHoraria());

        if ($inicio === null) {
            return null;
        }

        $inicio = $inicio->startOfDay()->utc();

        return $inicio->isPast() ? null : $inicio;
    }

    public function notas(): ?string
    {
        $notas = $this->validated('notas');

        return is_string($notas) ? $notas : null;
    }
}
