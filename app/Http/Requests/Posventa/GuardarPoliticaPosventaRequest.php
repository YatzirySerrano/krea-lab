<?php

namespace App\Http\Requests\Posventa;

use App\Enums\ReglaPersonalizados;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Política de posventa. Todo es opcional: vacío = pendiente de configurar (no se aplica ningún plazo inventado).
 */
class GuardarPoliticaPosventaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('posventa.politicas.configurar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $textoSinHtml = ['nullable', 'string', 'max:5000', 'not_regex:/<\s*\/?\s*[a-zA-Z!][^>]*>/'];

        return [
            'dias_ventana_devolucion' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'regla_personalizados' => ['nullable', Rule::enum(ReglaPersonalizados::class)],
            'dias_garantia' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'dias_vigencia_cotizacion' => ['nullable', 'integer', 'min:1', 'max:365'],
            'politica_devoluciones' => $textoSinHtml,
            'politica_garantias' => $textoSinHtml,
            'condiciones_cotizacion' => $textoSinHtml,
        ];
    }

    /**
     * @return array{dias_ventana_devolucion: int|null, regla_personalizados: string|null, dias_garantia: int|null, dias_vigencia_cotizacion: int|null, politica_devoluciones: string|null, politica_garantias: string|null, condiciones_cotizacion: string|null}
     */
    public function datos(): array
    {
        $entero = fn (string $campo): ?int => $this->filled($campo) ? $this->integer($campo) : null;
        $texto = fn (string $campo): ?string => $this->filled($campo) ? trim($this->string($campo)->toString()) : null;

        return [
            'dias_ventana_devolucion' => $entero('dias_ventana_devolucion'),
            'regla_personalizados' => $texto('regla_personalizados'),
            'dias_garantia' => $entero('dias_garantia'),
            'dias_vigencia_cotizacion' => $entero('dias_vigencia_cotizacion'),
            'politica_devoluciones' => $texto('politica_devoluciones'),
            'politica_garantias' => $texto('politica_garantias'),
            'condiciones_cotizacion' => $texto('condiciones_cotizacion'),
        ];
    }
}
