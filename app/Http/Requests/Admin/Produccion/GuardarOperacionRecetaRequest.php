<?php

namespace App\Http\Requests\Admin\Produccion;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Operación de receta. Tiempos en minutos por lote (DECIMAL 14,4).
 */
class GuardarOperacionRecetaRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('produccion.recetas.editar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['tipo_maquina_id', 'maquina_id', 'notas'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }

        foreach (['minutos_maquina', 'minutos_preparacion', 'minutos_mano_obra'] as $campo) {
            if ($this->input($campo) === '' || $this->input($campo) === null) {
                $this->merge([$campo => '0']);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'secuencia' => ['required', 'integer', 'min:1', 'max:999'],
            'nombre' => ['required', 'string', 'max:160'],
            'tipo_maquina_id' => ['nullable', 'integer', Rule::exists('tipos_maquina', 'id')],
            'maquina_id' => ['nullable', 'integer', Rule::exists('maquinas', 'id')],
            'minutos_maquina' => ['required', ...$this->reglasCantidadNoNegativa()],
            'unidades_por_lote' => $this->reglasCantidadPositiva(),
            'minutos_preparacion' => ['required', ...$this->reglasCantidadNoNegativa()],
            'minutos_mano_obra' => ['required', ...$this->reglasCantidadNoNegativa()],
            'notas' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{secuencia: int, nombre: string, tipo_maquina_id: int|null, maquina_id: int|null, minutos_maquina: string, unidades_por_lote: string, minutos_preparacion: string, minutos_mano_obra: string, notas: string|null}
     */
    public function datos(): array
    {
        $tipo = $this->validated('tipo_maquina_id');
        $maquina = $this->validated('maquina_id');
        $notas = $this->validated('notas');

        return [
            'secuencia' => (int) $this->validated('secuencia'),
            'nombre' => (string) $this->validated('nombre'),
            'tipo_maquina_id' => is_numeric($tipo) ? (int) $tipo : null,
            'maquina_id' => is_numeric($maquina) ? (int) $maquina : null,
            'minutos_maquina' => Decimal::normalizar((string) $this->validated('minutos_maquina')),
            'unidades_por_lote' => Decimal::normalizar((string) $this->validated('unidades_por_lote')),
            'minutos_preparacion' => Decimal::normalizar((string) $this->validated('minutos_preparacion')),
            'minutos_mano_obra' => Decimal::normalizar((string) $this->validated('minutos_mano_obra')),
            'notas' => is_string($notas) ? $notas : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tipo_maquina_id' => 'tipo de máquina',
            'maquina_id' => 'máquina',
            'minutos_maquina' => 'minutos de máquina',
            'unidades_por_lote' => 'unidades por lote',
            'minutos_preparacion' => 'minutos de preparación',
            'minutos_mano_obra' => 'minutos de mano de obra',
        ];
    }
}
