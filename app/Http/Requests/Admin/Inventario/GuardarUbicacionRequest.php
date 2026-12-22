<?php

namespace App\Http\Requests\Admin\Inventario;

use App\Enums\TipoUbicacionAlmacen;
use App\Models\Almacen;
use App\Models\UbicacionAlmacen;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarUbicacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventario.almacenes.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => mb_strtoupper(trim($this->input('codigo')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $almacen = $this->route('almacen');
        $ubicacion = $this->route('ubicacion');

        return [
            'codigo' => [
                'required', 'string', 'max:30', 'regex:/^[A-Z0-9._-]+$/',
                Rule::unique(UbicacionAlmacen::class, 'codigo')
                    ->where('almacen_id', $almacen instanceof Almacen ? $almacen->id : 0)
                    ->ignore($ubicacion instanceof UbicacionAlmacen ? $ubicacion->id : null),
            ],
            'nombre' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::enum(TipoUbicacionAlmacen::class)],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array{codigo: string, nombre: string, tipo: TipoUbicacionAlmacen, activo: bool}
     */
    public function datos(): array
    {
        return [
            'codigo' => $this->string('codigo')->toString(),
            'nombre' => $this->string('nombre')->trim()->toString(),
            'tipo' => TipoUbicacionAlmacen::from($this->string('tipo')->toString()),
            'activo' => $this->boolean('activo', true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['codigo' => 'código'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.regex' => 'El código solo admite letras, números, punto, guion y guion bajo.',
            'codigo.unique' => 'Ya existe una ubicación con ese código en este almacén.',
        ];
    }
}
