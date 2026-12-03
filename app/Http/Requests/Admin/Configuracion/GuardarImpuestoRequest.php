<?php

namespace App\Http\Requests\Admin\Configuracion;

use App\Models\Impuesto;
use App\Support\Decimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * La tasa se captura como porcentaje (p. ej. 16) y se guarda como fracción decimal exacta (0.160000).
 */
class GuardarImpuestoRequest extends FormRequest
{
    public const array TIPOS = ['traslado', 'retencion'];

    public function authorize(): bool
    {
        return $this->user()?->can('configuracion.catalogos.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('clave'))) {
            $this->merge(['clave' => mb_strtoupper(trim($this->input('clave')))]);
        }

        $porcentaje = $this->input('porcentaje');

        if (is_int($porcentaje) || is_float($porcentaje)) {
            $porcentaje = (string) $porcentaje;
        }

        if (is_string($porcentaje)) {
            $this->merge(['porcentaje' => str_replace(',', '.', trim($porcentaje))]);
        }
    }

    /**
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        $impuesto = $this->route('impuesto');

        return [
            'nombre' => ['required', 'string', 'max:80'],
            'clave' => [
                'required', 'string', 'max:30', 'regex:/^[A-Z0-9]+([_-][A-Z0-9]+)*$/',
                Rule::unique('impuestos', 'clave')->ignore($impuesto instanceof Impuesto ? $impuesto->getKey() : null),
            ],
            'tipo' => ['required', Rule::in(self::TIPOS)],
            'porcentaje' => [
                'required', 'string', 'regex:/^\d{1,3}(\.\d{1,4})?$/',
                function (string $atributo, mixed $valor, Closure $fallar): void {
                    if (is_string($valor) && preg_match('/^\d{1,3}(\.\d{1,4})?$/', $valor) && Decimal::comparar($valor, '100') === 1) {
                        $fallar('La tasa no puede ser mayor que 100 %.');
                    }
                },
            ],
            'activo' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['porcentaje' => 'tasa', 'activo' => 'estado'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'clave.regex' => 'La clave solo admite mayúsculas, números y separadores (_ -), p. ej. «IVA-TRASLADO».',
            'porcentaje.regex' => 'Captura la tasa como porcentaje entre 0 y 100, con hasta 4 decimales (p. ej. 16 u 8.5).',
        ];
    }

    /**
     * Convierte un porcentaje (texto) a fracción con 6 decimales usando BCMath: «16» → «0.160000».
     */
    public static function porcentajeATasa(string $porcentaje): string
    {
        return Decimal::dividir(Decimal::normalizar($porcentaje, Decimal::ESCALA_COSTO), '100', Decimal::ESCALA_COSTO);
    }

    /**
     * @return array{nombre: string, clave: string, tipo: string, tasa: string, activo: bool}
     */
    public function datos(): array
    {
        return [
            'nombre' => trim($this->string('nombre')->value()),
            'clave' => $this->string('clave')->value(),
            'tipo' => $this->string('tipo')->value(),
            'tasa' => self::porcentajeATasa($this->string('porcentaje')->value()),
            'activo' => $this->boolean('activo'),
        ];
    }
}
