<?php

namespace App\Http\Requests\Admin\Comercial;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\CalcularImportesPedido;
use App\Enums\ConceptoLinea;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\Cliente;
use App\Models\DireccionCliente;
use App\Models\Impuesto;
use App\Models\Pedido;
use App\Models\VarianteProducto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pedido administrativo en borrador. Solo se reciben variante, cantidad, descuentos y respuestas de
 * personalización; precios, impuestos e importes los calcula `CalcularImportesPedido` en el servidor. Las líneas
 * sin variante (servicio, envío) llevan su precio capturado.
 *
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 */
class GuardarPedidoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $pedido = $this->route('pedido');

        return $pedido instanceof Pedido
            ? $this->user()?->can('update', $pedido) ?? false
            : $this->user()?->can('create', Pedido::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cliente_id' => ['required', 'integer', Rule::exists('clientes', 'id')->where('activo', true)],
            'direccion_cliente_id' => ['nullable', 'integer', Rule::exists('direcciones_cliente', 'id')->where('cliente_id', $this->integer('cliente_id'))],
            'descuento_global' => $this->reglasPesos(false),
            'notas' => ['nullable', 'string', 'max:2000'],
            'notas_internas' => ['nullable', 'string', 'max:2000'],
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.variante_producto_id' => ['nullable', 'integer', Rule::exists('variantes_producto', 'id')],
            'lineas.*.concepto' => ['required_without:lineas.*.variante_producto_id', 'nullable', Rule::enum(ConceptoLinea::class)->only([ConceptoLinea::Servicio, ConceptoLinea::Envio])],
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

    /**
     * @return array{notas: string|null, notas_internas: string|null, direccion: DireccionCliente|null}
     */
    public function datos(): array
    {
        return [
            'notas' => $this->filled('notas') ? $this->string('notas')->toString() : null,
            'notas_internas' => $this->filled('notas_internas') ? $this->string('notas_internas')->toString() : null,
            'direccion' => $this->filled('direccion_cliente_id') ? DireccionCliente::query()->find($this->integer('direccion_cliente_id')) : null,
        ];
    }
}
