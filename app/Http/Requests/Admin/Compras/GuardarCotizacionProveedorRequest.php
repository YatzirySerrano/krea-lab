<?php

namespace App\Http\Requests\Admin\Compras;

use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Support\Permisos\VisibilidadPreciosCompra;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Cotización de proveedor. Los precios se capturan en pesos por unidad y se guardan en centavos por unidad
 * (DECIMAL 18,6). Quien registra debe poder ver precios de adquisición. Archivo opcional (PDF o imagen, 10 MB).
 */
class GuardarCotizacionProveedorRequest extends FormRequest
{
    use ValidaCantidadesEImportes;

    public const int TAMANO_MAXIMO_KB = 10240;

    public function authorize(): bool
    {
        $usuario = $this->user();

        return $usuario !== null && $usuario->can('compras.cotizaciones.gestionar') && VisibilidadPreciosCompra::preciosOrden($usuario);
    }

    protected function prepareForValidation(): void
    {
        foreach (['solicitud_compra_id', 'vigente_hasta', 'dias_entrega'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')->where('activo', true)->whereNull('deleted_at')],
            'solicitud_compra_id' => ['nullable', 'integer', Rule::exists('solicitudes_compra', 'id')],
            'referencia_proveedor' => ['nullable', 'string', 'max:60'],
            'fecha_cotizacion' => ['required', 'date_format:Y-m-d'],
            'vigente_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_cotizacion'],
            'dias_entrega' => ['nullable', 'integer', 'min:0', 'max:365'],
            'condiciones' => ['nullable', 'string', 'max:2000'],
            'archivo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:'.self::TAMANO_MAXIMO_KB],
            'quitar_archivo' => ['boolean'],
            'lineas' => ['required', 'array', 'min:1', 'max:200'],
            'lineas.*.articulo_inventario_id' => ['required', 'integer', 'distinct', Rule::exists('articulos_inventario', 'id')],
            'lineas.*.linea_solicitud_compra_id' => ['nullable', 'integer'],
            'lineas.*.cantidad' => $this->reglasCantidadPositiva(),
            'lineas.*.costo_unitario' => ['required', ...$this->reglasCostoEnPesos()],
            'lineas.*.impuesto_id' => ['nullable', 'integer', Rule::exists('impuestos', 'id')->where('activo', true)],
        ];
    }

    /**
     * @return array{proveedor_id: int, solicitud_compra_id: int|null, referencia_proveedor: string|null, fecha_cotizacion: string, vigente_hasta: string|null, dias_entrega: int|null, condiciones: string|null, lineas: list<array{articulo_inventario_id: int, linea_solicitud_compra_id: int|null, cantidad: string, costo_unitario: string, impuesto_id: int|null}>}
     */
    public function datos(): array
    {
        /** @var list<array{articulo_inventario_id: int|string, linea_solicitud_compra_id?: int|string|null, cantidad: string|int|float, costo_unitario: string|int|float, impuesto_id?: int|string|null}> $lineas */
        $lineas = $this->validated('lineas');
        $texto = fn (string $campo): ?string => $this->filled($campo) ? $this->string($campo)->trim()->toString() : null;

        return [
            'proveedor_id' => $this->integer('proveedor_id'),
            'solicitud_compra_id' => $this->filled('solicitud_compra_id') ? $this->integer('solicitud_compra_id') : null,
            'referencia_proveedor' => $texto('referencia_proveedor'),
            'fecha_cotizacion' => $this->string('fecha_cotizacion')->toString(),
            'vigente_hasta' => $texto('vigente_hasta'),
            'dias_entrega' => $this->filled('dias_entrega') ? $this->integer('dias_entrega') : null,
            'condiciones' => $texto('condiciones'),
            'lineas' => array_map(fn (array $linea): array => [
                'articulo_inventario_id' => (int) $linea['articulo_inventario_id'],
                'linea_solicitud_compra_id' => isset($linea['linea_solicitud_compra_id']) && $linea['linea_solicitud_compra_id'] !== '' ? (int) $linea['linea_solicitud_compra_id'] : null,
                'cantidad' => (string) $linea['cantidad'],
                'costo_unitario' => $this->pesosACentavosPorUnidad((string) $linea['costo_unitario']),
                'impuesto_id' => isset($linea['impuesto_id']) && $linea['impuesto_id'] !== '' ? (int) $linea['impuesto_id'] : null,
            ], $lineas),
        ];
    }

    public function archivo(): ?UploadedFile
    {
        $archivo = $this->file('archivo');

        return $archivo instanceof UploadedFile ? $archivo : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'proveedor_id' => 'proveedor',
            'fecha_cotizacion' => 'fecha de la cotización',
            'vigente_hasta' => 'vigencia',
            'dias_entrega' => 'días de entrega',
            'lineas.*.articulo_inventario_id' => 'artículo',
            'lineas.*.cantidad' => 'cantidad',
            'lineas.*.costo_unitario' => 'precio unitario',
            'lineas.*.impuesto_id' => 'impuesto',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archivo.mimes' => 'El archivo debe ser PDF o imagen (JPG, PNG o WebP).',
            'archivo.max' => 'El archivo no puede superar 10 MB.',
            'lineas.*.articulo_inventario_id.distinct' => 'El artículo está repetido en la cotización.',
        ];
    }
}
