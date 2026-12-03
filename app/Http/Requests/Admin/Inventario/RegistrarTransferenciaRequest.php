<?php

namespace App\Http\Requests\Admin\Inventario;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarTransferenciaRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public function authorize(): bool
    {
        return $this->user()?->can('inventario.movimientos.transferir') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'clave_idempotencia' => ['required', 'uuid'],
            'articulo_inventario_id' => ['required', 'integer', Rule::exists('articulos_inventario', 'id')->where('activo', true)],
            'almacen_origen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'almacen_destino_id' => ['required', 'integer', 'different:almacen_origen_id', Rule::exists('almacenes', 'id')->where('activo', true)],
            'cantidad' => $this->reglasCantidadPositiva(),
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'articulo_inventario_id' => 'artículo',
            'almacen_origen_id' => 'almacén de origen',
            'almacen_destino_id' => 'almacén destino',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['almacen_destino_id.different' => 'El almacén destino debe ser distinto del origen.'];
    }
}
