<?php

namespace App\Http\Requests\Admin;

use App\Support\Configuracion\DefinicionesConfiguracion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GuardarConfiguracionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $grupo = $this->grupo();

        return DefinicionesConfiguracion::existe($grupo)
            && ($this->user()?->can(DefinicionesConfiguracion::grupos()[$grupo]['permiso_editar']) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->grupo() === 'empresa' && is_string($this->input('rfc'))) {
            $this->merge(['rfc' => mb_strtoupper(trim($this->input('rfc')))]);
        }
    }

    /**
     * Solo se aceptan claves declaradas; los campos cifrados vacíos conservan su valor.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $grupo = $this->grupo();

        if (! DefinicionesConfiguracion::existe($grupo)) {
            return [];
        }

        return collect(DefinicionesConfiguracion::grupos()[$grupo]['campos'])
            ->mapWithKeys(fn (array $campo, string $clave): array => [
                $clave => ($campo['cifrado'] ?? false) ? ['sometimes', ...$campo['reglas']] : $campo['reglas'],
            ])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $grupo = $this->grupo();

        if (! DefinicionesConfiguracion::existe($grupo)) {
            return [];
        }

        return collect(DefinicionesConfiguracion::grupos()[$grupo]['campos'])
            ->map(fn (array $campo): string => mb_strtolower($campo['etiqueta']))
            ->all();
    }

    private function grupo(): string
    {
        $grupo = $this->route('grupo');

        return is_string($grupo) ? $grupo : '';
    }
}
