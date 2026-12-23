<?php

namespace App\Http\Requests\Admin\Finanzas;

use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\MetodoPago;
use App\Enums\MotivoReembolso;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\NotaCredito;
use App\Models\Pago;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reembolso manual de un cobro: sin nota de crédito (antes del reconocimiento, contra el saldo no aplicado) o con
 * nota de crédito (después), que debe ser del mismo cliente y venta que el cobro. Permiso sensible
 * `finanzas.reembolsos.autorizar`.
 */
class RegistrarReembolsoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $pago = $this->route('pago');

        return $pago instanceof Pago && ($this->user()?->can('reembolsar', $pago) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'monto' => $this->reglasPesos(),
            'motivo' => ['required', Rule::enum(MotivoReembolso::class)],
            'nota_credito_id' => ['nullable', 'integer', Rule::exists('notas_credito', 'id')],
            'cuenta_financiera_id' => ['nullable', 'integer', Rule::exists('cuentas_financieras', 'id')->where('activa', true)],
            'metodo' => ['nullable', Rule::enum(MetodoPago::class)],
            'descripcion' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    /**
     * La nota de crédito debe ser del mismo cliente y de la misma venta que el cobro (también en mostrador).
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $pago = $this->route('pago');

            if ($validator->errors()->has('nota_credito_id') || ! $pago instanceof Pago || ($nota = $this->notaCredito()) === null) {
                return;
            }

            if (($motivo = RegistrarReembolso::motivoNotaNoCorresponde($nota, $pago)) !== null) {
                $validator->errors()->add('nota_credito_id', $motivo);
            }
        }];
    }

    public function notaCredito(): ?NotaCredito
    {
        return $this->filled('nota_credito_id') ? NotaCredito::query()->find($this->integer('nota_credito_id')) : null;
    }
}
