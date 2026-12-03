<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Actions\Catalogo\Importe;
use App\Enums\TipoOpcionPersonalizacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Opción de personalización. Los cargos adicionales son precios de venta: requieren `editar_precios`.
 */
class GuardarOpcionPersonalizacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.productos.editar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $sinPrecios = fn (): bool => ! $this->puedeEditarPrecios();

        return [
            'etiqueta' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::enum(TipoOpcionPersonalizacion::class)],
            'es_obligatoria' => ['boolean'],
            'max_caracteres' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'costo_adicional' => [Rule::prohibitedIf($sinPrecios), ...ReglasCatalogo::pesos()],
            'dias_adicionales' => ['nullable', 'integer', 'min:0', 'max:365'],
            'instrucciones' => ReglasCatalogo::textoPlano(500),
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'activo' => ['boolean'],
            'valores' => ['present', 'array', 'max:100'],
            'valores.*.id' => ['nullable', 'integer'],
            'valores.*.valor' => ['required', 'string', 'max:120'],
            'valores.*.color_hex' => [Rule::requiredIf(fn (): bool => $this->input('tipo') === TipoOpcionPersonalizacion::Color->value), 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'valores.*.costo_adicional' => [Rule::prohibitedIf($sinPrecios), ...ReglasCatalogo::pesos()],
        ];
    }

    /**
     * @return array{etiqueta: string, tipo: TipoOpcionPersonalizacion, es_obligatoria: bool, max_caracteres: int|null, costo_adicional_centavos?: int, dias_adicionales: int, instrucciones: string|null, orden: int, activo: bool, valores: list<array{id?: int|null, valor: string, color_hex?: string|null, costo_adicional_centavos?: int}>}
     */
    public function datos(): array
    {
        $puedePrecios = $this->puedeEditarPrecios();

        $datos = [
            'etiqueta' => $this->string('etiqueta')->trim()->toString(),
            'tipo' => $this->enum('tipo', TipoOpcionPersonalizacion::class) ?? TipoOpcionPersonalizacion::Texto,
            'es_obligatoria' => $this->boolean('es_obligatoria'),
            'max_caracteres' => $this->filled('max_caracteres') ? $this->integer('max_caracteres') : null,
            'dias_adicionales' => $this->integer('dias_adicionales'),
            'instrucciones' => $this->filled('instrucciones') ? $this->string('instrucciones')->trim()->toString() : null,
            'orden' => $this->integer('orden'),
            'activo' => $this->boolean('activo', true),
            'valores' => [],
        ];

        if ($puedePrecios) {
            $datos['costo_adicional_centavos'] = Importe::aCentavosOpcional($this->input('costo_adicional')) ?? 0;
        }

        /** @var list<array{id?: int|string|null, valor: string, color_hex?: string|null, costo_adicional?: string|null}> $valores */
        $valores = array_values((array) $this->input('valores', []));

        foreach ($valores as $valor) {
            $fila = [
                'id' => isset($valor['id']) && $valor['id'] !== '' ? (int) $valor['id'] : null,
                'valor' => trim($valor['valor']),
                'color_hex' => isset($valor['color_hex']) && $valor['color_hex'] !== '' ? $valor['color_hex'] : null,
            ];

            if ($puedePrecios) {
                $fila['costo_adicional_centavos'] = Importe::aCentavosOpcional($valor['costo_adicional'] ?? null) ?? 0;
            }

            $datos['valores'][] = $fila;
        }

        return $datos;
    }

    private function puedeEditarPrecios(): bool
    {
        return $this->user()?->can('catalogo.productos.editar_precios') ?? false;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ReglasCatalogo::mensajes(),
            'costo_adicional.prohibited' => 'No tienes permiso para modificar cargos adicionales.',
            'valores.*.costo_adicional.prohibited' => 'No tienes permiso para modificar cargos adicionales.',
            'valores.*.color_hex.regex' => 'Usa un color hexadecimal de 6 dígitos, p. ej. #1A2B3C.',
            'valores.*.color_hex.required' => 'Indica el color de cada valor.',
            'valores.*.valor.required' => 'Cada valor necesita un texto.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['costo_adicional' => 'cargo adicional', 'valores.*.costo_adicional' => 'cargo adicional', 'max_caracteres' => 'máximo de caracteres', 'dias_adicionales' => 'días adicionales'];
    }
}
