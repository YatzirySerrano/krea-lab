<?php

namespace App\Http\Requests\Admin\Maquinaria;

use App\Support\Formato;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Uso manual. Inicio y fin se capturan en hora local comercial (`Y-m-d\TH:i`) y se guardan en UTC.
 */
class RegistrarUsoMaquinaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maquinaria.mantenimientos.registrar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'inicio' => ['required', 'date_format:Y-m-d\TH:i'],
            'fin' => ['required', 'date_format:Y-m-d\TH:i', 'after:inicio'],
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function inicio(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d\TH:i', (string) $this->validated('inicio'), Formato::zonaHoraria())->utc();
    }

    public function fin(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d\TH:i', (string) $this->validated('fin'), Formato::zonaHoraria())->utc();
    }
}
