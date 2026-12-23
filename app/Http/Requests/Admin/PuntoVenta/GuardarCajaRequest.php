<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Models\Caja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $caja = $this->route('caja');

        return $caja instanceof Caja ? ($this->user()?->can('update', $caja) ?? false) : ($this->user()?->can('create', Caja::class) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $caja = $this->route('caja');
        $id = $caja instanceof Caja ? $caja->id : null;
        $cuenta = fn (bool $requerida): array => [$requerida ? 'required' : 'nullable', 'integer', Rule::exists('cuentas_financieras', 'id')->where('activa', true)];

        return [
            'nombre' => ['required', 'string', 'max:80'],
            'clave' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('cajas', 'clave')->ignore($id)],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'cuenta_efectivo_id' => [...$cuenta(true), Rule::unique('cajas', 'cuenta_efectivo_id')->ignore($id)],
            'cuenta_tarjeta_id' => [...$cuenta(false), 'different:cuenta_efectivo_id'],
            'cuenta_transferencia_id' => [...$cuenta(false), 'different:cuenta_efectivo_id'],
            'activa' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cuenta_efectivo_id.unique' => 'Esa cuenta ya es el efectivo de otra caja: cada caja necesita su propia cuenta.'];
    }

    /**
     * @return array{nombre: string, clave: string, almacen_id: int, cuenta_efectivo_id: int, cuenta_tarjeta_id: int|null, cuenta_transferencia_id: int|null, activa: bool}
     */
    public function datos(): array
    {
        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'clave' => mb_strtoupper($this->string('clave')->trim()->toString()),
            'almacen_id' => $this->integer('almacen_id'),
            'cuenta_efectivo_id' => $this->integer('cuenta_efectivo_id'),
            'cuenta_tarjeta_id' => $this->filled('cuenta_tarjeta_id') ? $this->integer('cuenta_tarjeta_id') : null,
            'cuenta_transferencia_id' => $this->filled('cuenta_transferencia_id') ? $this->integer('cuenta_transferencia_id') : null,
            'activa' => $this->boolean('activa'),
        ];
    }
}
