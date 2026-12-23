<?php

namespace App\Http\Requests\Admin\Comercial;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\CalcularImportesPedido;
use App\Actions\Comercial\GestionarCotizaciones;
use App\Enums\ConceptoLinea;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\Impuesto;
use App\Models\VarianteProducto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Borrador de cotización. Igual que un pedido: se reciben variante, cantidad, descuentos y respuestas de
 * personalización; precios e importes los calcula el servidor. Las líneas libres (proyectos a medida, servicios,
 * envío) llevan concepto, descripción y precio capturados.
 *
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 * @phpstan-import-type DatosCotizacion from GestionarCotizaciones
 */
class GuardarCotizacionRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $cotizacion = $this->route('cotizacion');

        return $cotizacion instanceof Cotizacion
            ? $this->user()?->can('update', $cotizacion) ?? false
            : $this->user()?->can('create', Cotizacion::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cliente_id' => ['required', 'integer', Rule::exists('clientes', 'id')->where('activo', true)],
            'titulo' => ['required', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'condiciones' => ['nullable', 'string', 'max:5000'],
            'notas_internas' => ['nullable', 'string', 'max:2000'],
            'vigente_hasta' => ['nullable', 'date_format:Y-m-d'],
            'descuento_global' => $this->reglasPesos(false),
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.variante_producto_id' => ['nullable', 'integer', Rule::exists('variantes_producto', 'id')],
            'lineas.*.concepto' => ['required_without:lineas.*.variante_producto_id', 'nullable', Rule::enum(ConceptoLinea::class)->only([ConceptoLinea::Producto, ConceptoLinea::Servicio, ConceptoLinea::Envio])],
            'lineas.*.descripcion' => ['required_without:lineas.*.variante_producto_id', 'nullable', 'string', 'max:200'],
            'lineas.*.precio' => ['required_without:lineas.*.variante_producto_id', 'nullable', 'string', 'regex:'.Importe::PATRON_PESOS],
            'lineas.*.precio_incluye_impuestos' => ['boolean'],
            'lineas.*.impuesto_id' => ['nullable', 'integer', Rule::exists('impuestos', 'id')->where('activo', true)],
            'lineas.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'lineas.*.descuento' => $this->reglasPesos(false),
            'lineas.*.personalizacion' => ['nullable', 'array'],
        ];
    }

    public function cliente(): Cliente
    {
        return Cliente::query()->findOrFail($this->integer('cliente_id'));
    }

    public function descuentoGlobal(): int
    {
        return $this->centavosOpcional('descuento_global') ?? 0;
    }

    /**
     * @return DatosCotizacion
     */
    public function datos(): array
    {
        $texto = fn (string $campo): ?string => $this->filled($campo) ? $this->string($campo)->toString() : null;

        return [
            'titulo' => $this->string('titulo')->toString(),
            'descripcion' => $texto('descripcion'),
            'condiciones' => $texto('condiciones'),
            'notas_internas' => $texto('notas_internas'),
            'vigente_hasta' => $texto('vigente_hasta'),
        ];
    }

    /**
     * @return list<LineaEntrada>
     */
    public function lineas(): array
    {
        /** @var list<array<string, mixed>> $lineas */
        $lineas = array_values($this->validated('lineas'));
        $variantes = VarianteProducto::query()->with('producto.impuesto')->findMany(array_filter(array_column($lineas, 'variante_producto_id')))->keyBy('id');
        $impuestos = Impuesto::query()->findMany(array_filter(array_column($lineas, 'impuesto_id')))->keyBy('id');

        return array_map(function (array $linea) use ($variantes, $impuestos): array {
            $descuento = Importe::aCentavosOpcional($linea['descuento'] ?? null) ?? 0;

            if (! empty($linea['variante_producto_id'])) {
                return [
                    'variante' => $variantes->get((int) $linea['variante_producto_id']),
                    'cantidad' => (string) $linea['cantidad'],
                    'descuento_centavos' => $descuento,
                    'personalizacion' => $linea['personalizacion'] ?? null,
                ];
            }

            return [
                'concepto' => ConceptoLinea::from((string) $linea['concepto']),
                'descripcion' => (string) $linea['descripcion'],
                'cantidad' => (string) $linea['cantidad'],
                'precio_lista_centavos' => Importe::aCentavos((string) $linea['precio']),
                'precio_incluye_impuestos' => (bool) ($linea['precio_incluye_impuestos'] ?? false),
                'impuesto' => isset($linea['impuesto_id']) ? $impuestos->get((int) $linea['impuesto_id']) : null,
                'descuento_centavos' => $descuento,
            ];
        }, $lineas);
    }
}
