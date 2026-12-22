<?php

namespace App\Http\Requests\Admin\Finanzas\Concerns;

use App\Actions\Catalogo\Importe;
use App\Models\CuentaFinanciera;
use App\Services\Finanzas\RangoComercial;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * Reglas y conversiones comunes de formularios comerciales y financieros. Importes en pesos (texto con hasta dos
 * decimales) → centavos con BCMath; fechas por día comercial → instante UTC.
 */
trait ReglasFinancieras
{
    /**
     * @return list<mixed>
     */
    protected function reglasPesos(bool $requerido = true): array
    {
        return [$requerido ? 'required' : 'nullable', 'string', 'regex:'.Importe::PATRON_PESOS];
    }

    /**
     * @return list<mixed>
     */
    protected function reglasCuentaActiva(): array
    {
        return ['required', 'integer', Rule::exists('cuentas_financieras', 'id')->where('activa', true)];
    }

    /**
     * @return list<string>
     */
    protected function reglasClave(): array
    {
        return ['required', 'string', 'uuid'];
    }

    protected function centavos(string $campo): int
    {
        return Importe::aCentavos($this->string($campo)->toString());
    }

    protected function centavosOpcional(string $campo): ?int
    {
        return Importe::aCentavosOpcional($this->input($campo));
    }

    protected function cuenta(string $campo = 'cuenta_financiera_id'): CuentaFinanciera
    {
        return CuentaFinanciera::query()->findOrFail($this->integer($campo));
    }

    protected function instante(string $campo): CarbonImmutable
    {
        return $this->filled($campo) ? RangoComercial::instanteDe($this->string($campo)->toString()) : CarbonImmutable::now();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.regex' => 'Captura el importe en pesos, con hasta dos decimales.',
            'motivo.required' => 'Indica el motivo.',
            'clave_idempotencia.*' => 'Recarga la página e intenta de nuevo.',
        ];
    }
}
