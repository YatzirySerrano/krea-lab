<?php

namespace App\Http\Requests\Admin\Finanzas;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Acciones con motivo obligatorio sobre un registro (cancelar con reversa, reabrir periodo). Autoriza con la
 * policy del modelo de la ruta: la habilidad es el último segmento del nombre de ruta (`cancelar`, `reabrir`).
 */
class MotivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ruta = $this->route();
        $modelo = collect($ruta?->parameters() ?? [])->first(fn (mixed $parametro): bool => $parametro instanceof Model);
        $nombre = (string) $ruta?->getName();
        $habilidad = substr($nombre, (int) strrpos($nombre, '.') + 1);

        return $modelo instanceof Model && in_array($habilidad, ['cancelar', 'reabrir'], true) && ($this->user()?->can($habilidad, $modelo) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'min:3', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['motivo.required' => 'Indica el motivo.'];
    }

    public function motivo(): string
    {
        return $this->string('motivo')->trim()->toString();
    }
}
