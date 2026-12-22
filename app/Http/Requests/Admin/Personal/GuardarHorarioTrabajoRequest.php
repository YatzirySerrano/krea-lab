<?php

namespace App\Http\Requests\Admin\Personal;

use App\Models\HorarioTrabajo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Horario: al menos un día laborable (1 = lunes … 7 = domingo), sin días repetidos, salida posterior a la entrada.
 */
class GuardarHorarioTrabajoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('personal.catalogos.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => trim($this->input('nombre'))]);
        }

        if ($this->input('descripcion') === '') {
            $this->merge(['descripcion' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $actual = $this->route('horario');

        return [
            'nombre' => ['required', 'string', 'max:120', Rule::unique('horarios_trabajo', 'nombre')->ignore($actual instanceof HorarioTrabajo ? $actual->id : null)],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'minutos_tolerancia' => ['required', 'integer', 'min:0', 'max:240'],
            'activo' => ['boolean'],
            'dias' => ['required', 'array', 'min:1', 'max:7'],
            'dias.*.dia' => ['required', 'integer', 'between:1,7', 'distinct'],
            'dias.*.entrada' => ['required', 'date_format:H:i'],
            'dias.*.salida' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ((array) $this->input('dias', []) as $indice => $dia) {
                if (is_array($dia) && is_string($dia['entrada'] ?? null) && is_string($dia['salida'] ?? null) && $dia['salida'] <= $dia['entrada']) {
                    $validator->errors()->add("dias.{$indice}.salida", 'La salida debe ser posterior a la entrada (no se admiten turnos que crucen la medianoche).');
                }
            }
        }];
    }

    /**
     * @return list<array{dia: int, entrada: string, salida: string}>
     */
    public function dias(): array
    {
        /** @var list<array{dia: int|string, entrada: string, salida: string}> $dias */
        $dias = $this->validated('dias');

        $normalizados = array_map(fn (array $dia): array => ['dia' => (int) $dia['dia'], 'entrada' => $dia['entrada'], 'salida' => $dia['salida']], $dias);
        usort($normalizados, fn (array $a, array $b): int => $a['dia'] <=> $b['dia']);

        return $normalizados;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['minutos_tolerancia' => 'minutos de tolerancia', 'dias' => 'días laborables', 'dias.*.dia' => 'día', 'dias.*.entrada' => 'entrada', 'dias.*.salida' => 'salida'];
    }
}
