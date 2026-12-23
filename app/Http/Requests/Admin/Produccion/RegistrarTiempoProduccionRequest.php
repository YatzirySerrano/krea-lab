<?php

namespace App\Http\Requests\Admin\Produccion;

use App\Enums\TipoTiempoProduccion;
use App\Support\Formato;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Tiempo de máquina o de mano de obra de una OP. Se captura con inicio y fin en hora local comercial
 * (`Y-m-d\TH:i`) o, desde la pantalla de taller, como minutos transcurridos que terminan ahora.
 */
class RegistrarTiempoProduccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('produccion.ordenes.ejecutar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoTiempoProduccion::class)],
            'minutos' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'inicio' => ['required_without:minutos', 'nullable', 'date_format:Y-m-d\TH:i'],
            'fin' => ['required_without:minutos', 'nullable', 'date_format:Y-m-d\TH:i', 'after:inicio'],
            'operacion_receta_id' => ['nullable', 'integer', Rule::exists('operaciones_receta', 'id')],
            'maquina_id' => ['nullable', 'integer', Rule::exists('maquinas', 'id')],
            'empleado_id' => ['nullable', 'integer', Rule::exists('empleados', 'id')],
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function tipo(): TipoTiempoProduccion
    {
        return TipoTiempoProduccion::from((string) $this->validated('tipo'));
    }

    public function inicio(): Carbon
    {
        $minutos = $this->validated('minutos');

        if (is_numeric($minutos)) {
            return $this->fin()->subMinutes((int) $minutos);
        }

        return Carbon::createFromFormat('Y-m-d\TH:i', (string) $this->validated('inicio'), Formato::zonaHoraria())->utc();
    }

    public function fin(): Carbon
    {
        if (is_numeric($this->validated('minutos'))) {
            return Carbon::now()->utc()->startOfMinute();
        }

        return Carbon::createFromFormat('Y-m-d\TH:i', (string) $this->validated('fin'), Formato::zonaHoraria())->utc();
    }

    public function idOpcional(string $campo): ?int
    {
        $valor = $this->validated($campo);

        return is_numeric($valor) ? (int) $valor : null;
    }

    public function notas(): ?string
    {
        $notas = $this->validated('notas');

        return is_string($notas) ? $notas : null;
    }
}
