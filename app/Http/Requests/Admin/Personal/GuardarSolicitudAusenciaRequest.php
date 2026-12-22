<?php

namespace App\Http\Requests\Admin\Personal;

use App\Enums\TipoAusencia;
use App\Models\SolicitudAusencia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarSolicitudAusenciaRequest extends FormRequest
{
    public const int DIAS_MAXIMOS = 366;

    public function authorize(): bool
    {
        return $this->user()?->can('create', SolicitudAusencia::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'empleado_id' => ['required', 'integer', Rule::exists('empleados', 'id')],
            'tipo' => ['required', Rule::enum(TipoAusencia::class)],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', function (string $atributo, mixed $valor, \Closure $fallar): void {
                $inicio = $this->input('fecha_inicio');

                if (is_string($valor) && is_string($inicio) && strtotime($valor) !== false && strtotime($inicio) !== false
                    && (strtotime($valor) - strtotime($inicio)) / 86400 >= self::DIAS_MAXIMOS) {
                    $fallar('Una solicitud no puede abarcar más de '.self::DIAS_MAXIMOS.' días.');
                }
            }],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['empleado_id' => 'empleado', 'fecha_inicio' => 'fecha de inicio', 'fecha_fin' => 'fecha de término'];
    }
}
