<?php

namespace App\Http\Requests\Admin\Maquinaria;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Models\Maquina;
use App\Support\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de máquinas. Importes capturados en pesos y guardados en centavos (BCMath).
 * El estado no se edita aquí: usa la acción de cambio de estado (auditada con motivo).
 */
class GuardarMaquinaRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('maquinaria.maquinas.administrar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach ($this->all() as $campo => $valor) {
            if ($valor === '') {
                $this->merge([$campo => null]);
            }
        }

        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => mb_strtoupper(trim($this->input('codigo')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maquina = $this->route('maquina');

        return [
            'codigo' => ['required', 'string', 'max:30', Rule::unique('maquinas', 'codigo')->ignore($maquina instanceof Maquina ? $maquina->id : null)],
            'nombre' => ['required', 'string', 'max:160'],
            'tipo_maquina_id' => ['required', 'integer', Rule::exists('tipos_maquina', 'id')],
            'marca' => ['nullable', 'string', 'max:120'],
            'modelo' => ['nullable', 'string', 'max:120'],
            'numero_serie' => ['nullable', 'string', 'max:120'],
            'fecha_adquisicion' => ['nullable', 'date_format:Y-m-d'],
            'costo_adquisicion' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'valor_residual' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999', 'lte:costo_adquisicion'],
            'vida_util_horas' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'],
            'garantia_hasta' => ['nullable', 'date_format:Y-m-d'],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')],
            'ubicacion' => ['nullable', 'string', 'max:160'],
            'usuario_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('activo', true)],
            'empleado_id' => ['nullable', 'integer', Rule::exists('empleados', 'id')->where('estado', 'activo')],
            'horometro_inicial_horas' => ['nullable', ...$this->reglasCantidadNoNegativa()],
            'potencia_watts' => ['nullable', ...$this->reglasCantidadNoNegativa()],
            'factor_uso_potencia' => ['nullable', 'numeric', 'decimal:0,6', 'gt:0', 'max:1'],
            'costo_operativo_por_hora' => ['nullable', ...$this->reglasCostoEnPesos()],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datosMaquina(): array
    {
        $datos = $this->safe()->except(['costo_adquisicion', 'valor_residual', 'costo_operativo_por_hora']);
        $datos['costo_adquisicion_centavos'] = $this->centavos($this->validated('costo_adquisicion'));
        $datos['valor_residual_centavos'] = $this->centavos($this->validated('valor_residual'));
        $costoOperativo = $this->validated('costo_operativo_por_hora');
        $datos['costo_operativo_centavos_por_hora'] = is_numeric($costoOperativo) ? $this->pesosACentavosPorUnidad((string) $costoOperativo) : null;
        $datos['horometro_inicial_horas'] ??= '0';
        $datos['factor_uso_potencia'] ??= '1';

        return $datos;
    }

    private function centavos(mixed $pesos): ?int
    {
        return is_numeric($pesos) ? Decimal::redondearEntero(Decimal::multiplicar(Decimal::normalizar((string) $pesos, 2), '100', 2)) : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'codigo' => 'código',
            'tipo_maquina_id' => 'tipo de máquina',
            'numero_serie' => 'número de serie',
            'fecha_adquisicion' => 'fecha de adquisición',
            'costo_adquisicion' => 'costo de adquisición',
            'valor_residual' => 'valor residual',
            'vida_util_horas' => 'vida útil',
            'garantia_hasta' => 'garantía',
            'almacen_id' => 'almacén',
            'usuario_id' => 'responsable',
            'empleado_id' => 'operador responsable',
            'horometro_inicial_horas' => 'horómetro inicial',
            'potencia_watts' => 'consumo eléctrico',
            'factor_uso_potencia' => 'factor de uso',
            'costo_operativo_por_hora' => 'costo operativo por hora',
        ];
    }
}
