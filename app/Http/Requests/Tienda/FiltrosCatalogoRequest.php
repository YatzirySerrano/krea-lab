<?php

namespace App\Http\Requests\Tienda;

use App\Services\Tienda\CatalogoPublico;
use App\Services\Tienda\PresentadorProductos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros públicos del catálogo (query string). Los valores inválidos se rechazan con 422/redirección.
 *
 * `atributos[<slug-atributo>][]=<slug-valor>`; precios en pesos enteros.
 */
class FiltrosCatalogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $slug = ['nullable', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'];

        return [
            'q' => ['nullable', 'string', 'max:100'],
            'categoria' => $slug,
            'coleccion' => $slug,
            'atributos' => ['nullable', 'array', 'max:10'],
            'atributos.*' => ['array', 'max:30'],
            'atributos.*.*' => ['string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'disponibilidad' => ['nullable', Rule::in([PresentadorProductos::EN_EXISTENCIA, PresentadorProductos::BAJO_PEDIDO])],
            'precio_min' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'precio_max' => ['nullable', 'integer', 'min:0', 'max:10000000', 'gte:precio_min'],
            'personalizable' => ['nullable', 'boolean'],
            'orden' => ['nullable', Rule::in(CatalogoPublico::ORDENES)],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /**
     * @return array{q: string|null, categoria: string|null, coleccion: string|null, atributos: array<string, list<string>>, disponibilidad: string|null, precio_min: int|null, precio_max: int|null, personalizable: bool, orden: string}
     */
    public function filtros(): array
    {
        $atributos = [];

        foreach ((array) $this->input('atributos', []) as $atributo => $valores) {
            if (is_string($atributo) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $atributo) === 1 && is_array($valores)) {
                $atributos[$atributo] = array_values(array_filter($valores, 'is_string'));
            }
        }

        $texto = $this->filled('q') ? trim($this->string('q')->toString()) : null;

        return [
            'q' => $texto === '' ? null : $texto,
            'categoria' => $this->filled('categoria') ? $this->string('categoria')->toString() : null,
            'coleccion' => $this->filled('coleccion') ? $this->string('coleccion')->toString() : null,
            'atributos' => $atributos,
            'disponibilidad' => $this->filled('disponibilidad') ? $this->string('disponibilidad')->toString() : null,
            'precio_min' => $this->filled('precio_min') ? $this->integer('precio_min') : null,
            'precio_max' => $this->filled('precio_max') ? $this->integer('precio_max') : null,
            'personalizable' => $this->boolean('personalizable'),
            'orden' => $this->filled('orden') ? $this->string('orden')->toString() : 'relevancia',
        ];
    }
}
