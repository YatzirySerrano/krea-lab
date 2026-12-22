<?php

namespace App\Http\Requests\Admin\Inventario;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Http\Requests\Admin\Inventario\Concerns\ValidaUbicacionYLote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Transferencia entre almacenes o entre ubicaciones de un mismo almacén. El lote (si el artículo lo controla)
 * debe existir: sale y entra el mismo lote.
 */
class RegistrarTransferenciaRequest extends FormRequest
{
    use ValidaCantidadesEImportes, ValidaUbicacionYLote;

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
            'almacen_destino_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'ubicacion_origen_id' => ['nullable', 'integer', $this->reglaUbicacionDe('almacen_origen_id')],
            'ubicacion_destino_id' => ['nullable', 'integer', $this->reglaUbicacionDe('almacen_destino_id')],
            'lote_codigo' => ['nullable', 'string', 'max:60'],
            'cantidad' => $this->reglasCantidadPositiva(),
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $mismoAlmacen = (int) $this->input('almacen_origen_id') === (int) $this->input('almacen_destino_id');
            $mismaUbicacion = (int) $this->input('ubicacion_origen_id') === (int) $this->input('ubicacion_destino_id');

            if ($mismoAlmacen && $mismaUbicacion) {
                $validator->errors()->add('almacen_destino_id', 'El destino debe ser otro almacén u otra ubicación del mismo almacén.');
            }
        }];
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
            'ubicacion_origen_id' => 'ubicación de origen',
            'ubicacion_destino_id' => 'ubicación destino',
            'lote_codigo' => 'lote',
        ];
    }
}
