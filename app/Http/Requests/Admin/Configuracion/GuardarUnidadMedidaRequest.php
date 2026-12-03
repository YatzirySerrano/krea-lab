<?php

namespace App\Http\Requests\Admin\Configuracion;

use App\Enums\MagnitudUnidad;
use App\Models\UnidadMedida;
use App\Support\Decimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GuardarUnidadMedidaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('configuracion.catalogos.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('clave'))) {
            $this->merge(['clave' => mb_strtolower(trim($this->input('clave')))]);
        }

        if (is_string($this->input('factor_base'))) {
            $this->merge(['factor_base' => trim($this->input('factor_base'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:60'],
            'clave' => [
                'required', 'string', 'max:20', 'regex:/^[a-z0-9]+([._-][a-z0-9]+)*$/',
                Rule::unique('unidades_medida', 'clave')->ignore($this->unidad()?->getKey()),
            ],
            'magnitud' => ['required', Rule::enum(MagnitudUnidad::class)],
            'factor_base' => [
                'required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/',
                function (string $atributo, mixed $valor, Closure $fallar): void {
                    if (is_string($valor) && preg_match('/^\d{1,12}(\.\d{1,6})?$/', $valor) && ! Decimal::esPositivo($valor)) {
                        $fallar('El factor base debe ser mayor que cero.');
                    }
                },
            ],
            'decimales' => ['required', 'integer', 'min:0', 'max:6'],
            'activo' => ['required', 'boolean'],
        ];
    }

    /**
     * Una unidad con artículos de inventario no puede cambiar de magnitud ni de factor: alteraría las cantidades registradas.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $unidad = $this->unidad();

                if ($unidad === null || $validator->errors()->isNotEmpty() || ! $unidad->articulos()->exists()) {
                    return;
                }

                if ($this->input('magnitud') !== $unidad->magnitud->value) {
                    $validator->errors()->add('magnitud', 'La unidad ya se usa en inventario; no puede cambiar de magnitud.');
                }

                if (Decimal::comparar((string) $this->input('factor_base'), $unidad->factor_base) !== 0) {
                    $validator->errors()->add('factor_base', 'La unidad ya se usa en inventario; no puede cambiar su factor base.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['factor_base' => 'factor base', 'decimales' => 'decimales', 'activo' => 'estado'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'clave.regex' => 'La clave solo admite minúsculas, números y separadores (. _ -), p. ej. «kg» o «m2».',
            'factor_base.regex' => 'El factor base debe ser un número con hasta 6 decimales, sin signo.',
        ];
    }

    /**
     * Datos normalizados para guardar.
     *
     * @return array{nombre: string, clave: string, magnitud: string, factor_base: string, decimales: int, activo: bool}
     */
    public function datos(): array
    {
        return [
            'nombre' => trim($this->string('nombre')->value()),
            'clave' => $this->string('clave')->value(),
            'magnitud' => $this->string('magnitud')->value(),
            'factor_base' => Decimal::normalizar($this->string('factor_base')->value(), Decimal::ESCALA_COSTO),
            'decimales' => $this->integer('decimales'),
            'activo' => $this->boolean('activo'),
        ];
    }

    private function unidad(): ?UnidadMedida
    {
        $unidad = $this->route('unidad');

        return $unidad instanceof UnidadMedida ? $unidad : null;
    }
}
