<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Enums\AlcancePromocion;
use App\Enums\TipoDescuentoPromocion;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Promocion;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Promoción. La vigencia se captura como fecha y hora locales de la zona comercial y se guarda en UTC.
 */
class GuardarPromocionRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $promocion = $this->route('promocion');

        return $promocion instanceof Promocion ? ($this->user()?->can('update', $promocion) ?? false) : ($this->user()?->can('create', Promocion::class) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $porcentaje = $this->input('tipo_descuento') === TipoDescuentoPromocion::Porcentaje->value;
        $tabla = match ($this->input('alcance')) {
            AlcancePromocion::Productos->value => 'productos',
            AlcancePromocion::Categorias->value => 'categorias_productos',
            AlcancePromocion::Colecciones->value => 'colecciones',
            default => null,
        };

        return [
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'tipo_descuento' => ['required', Rule::enum(TipoDescuentoPromocion::class)],
            'porcentaje' => [$porcentaje ? 'required' : 'nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'monto' => $this->reglasPesos(! $porcentaje),
            'alcance' => ['required', Rule::enum(AlcancePromocion::class)],
            'objetivos' => ['nullable', 'array', 'max:200'],
            'objetivos.*' => $tabla === null ? ['integer'] : ['integer', "exists:{$tabla},id"],
            'minimo_compra' => $this->reglasPesos(false),
            'inicia_en' => ['required', 'date_format:Y-m-d\TH:i'],
            'termina_en' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:inicia_en'],
            'limite_usos_total' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'limite_usos_por_cliente' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'acumulable' => ['required', 'boolean'],
            'prioridad' => ['nullable', 'integer', 'min:-1000', 'max:1000'],
            'canal_tienda_en_linea' => ['required', 'boolean'],
            'canal_punto_venta' => ['required', 'boolean'],
            'requiere_cupon' => ['required', 'boolean'],
            'activa' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'porcentaje.regex' => 'Porcentaje inválido (hasta dos decimales).',
            'monto.regex' => 'Captura el importe en pesos, con hasta dos decimales.',
            'minimo_compra.regex' => 'Captura el importe en pesos, con hasta dos decimales.',
            'termina_en.after' => 'El fin debe ser posterior al inicio.',
        ];
    }

    /**
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [function ($validator): void {
            $porcentaje = $this->input('porcentaje');

            if ($this->input('tipo_descuento') === TipoDescuentoPromocion::Porcentaje->value && is_string($porcentaje) && is_numeric($porcentaje)
                && (bccomp($porcentaje, '0', 4) <= 0 || bccomp($porcentaje, '100', 4) > 0)) {
                $validator->errors()->add('porcentaje', 'El porcentaje debe ser mayor que 0 y hasta 100.');
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        $instante = fn (?string $valor): ?CarbonImmutable => $valor === null || $valor === '' ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i', $valor, Formato::zonaHoraria())?->utc();

        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'descripcion' => $this->filled('descripcion') ? $this->string('descripcion')->trim()->toString() : null,
            'tipo_descuento' => TipoDescuentoPromocion::from($this->string('tipo_descuento')->toString()),
            'porcentaje' => $this->filled('porcentaje') ? $this->string('porcentaje')->toString() : null,
            'monto_centavos' => Importe::aCentavosOpcional($this->input('monto')),
            'alcance' => AlcancePromocion::from($this->string('alcance')->toString()),
            'minimo_compra_centavos' => Importe::aCentavosOpcional($this->input('minimo_compra')) ?? 0,
            'inicia_en' => $instante($this->string('inicia_en')->toString()),
            'termina_en' => $instante($this->input('termina_en')),
            'limite_usos_total' => $this->filled('limite_usos_total') ? $this->integer('limite_usos_total') : null,
            'limite_usos_por_cliente' => $this->filled('limite_usos_por_cliente') ? $this->integer('limite_usos_por_cliente') : null,
            'acumulable' => $this->boolean('acumulable'),
            'prioridad' => $this->integer('prioridad'),
            'canal_tienda_en_linea' => $this->boolean('canal_tienda_en_linea'),
            'canal_punto_venta' => $this->boolean('canal_punto_venta'),
            'requiere_cupon' => $this->boolean('requiere_cupon'),
            'activa' => $this->boolean('activa'),
        ];
    }

    /**
     * @return list<int>
     */
    public function objetivos(): array
    {
        /** @var list<int|string> $objetivos */
        $objetivos = $this->validated('objetivos') ?? [];

        return array_map(fn (int|string $id): int => (int) $id, $objetivos);
    }
}
