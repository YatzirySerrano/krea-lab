<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * Las cuentas del personal (y la del último superadministrador) no se eliminan por autoservicio: se desactivan
     * desde el ERP para conservar la trazabilidad y la regla del último superadministrador (docs/SECURITY.md).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $usuario = $this->user();

                if ($usuario instanceof User && ($usuario->esSuperadministrador() || $usuario->tieneAccesoErp())) {
                    $validator->errors()->add('password', 'Las cuentas del personal no se eliminan desde aquí; solicita su desactivación a un administrador.');
                }
            },
        ];
    }
}
