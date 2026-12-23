<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\SesionCaja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CerrarSesionCajaRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $sesion = $this->route('sesion');

        return $sesion instanceof SesionCaja && ($this->user()?->can('cerrar', $sesion) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'contado' => $this->reglasPesos(! $this->filled('arqueo')),
            'arqueo' => ['nullable', 'array', 'max:30'],
            'arqueo.*.denominacion_centavos' => ['required', 'integer', 'min:1', 'max:100000000'],
            'arqueo.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
            'notas' => ['nullable', 'string', 'max:500'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    /**
     * @return list<array{denominacion_centavos: int, cantidad: int}>|null
     */
    public function arqueo(): ?array
    {
        /** @var list<array{denominacion_centavos: int|string, cantidad: int|string}>|null $arqueo */
        $arqueo = $this->validated('arqueo');

        if ($arqueo === null || $arqueo === []) {
            return null;
        }

        return array_map(fn (array $f): array => ['denominacion_centavos' => (int) $f['denominacion_centavos'], 'cantidad' => (int) $f['cantidad']], $arqueo);
    }
}
