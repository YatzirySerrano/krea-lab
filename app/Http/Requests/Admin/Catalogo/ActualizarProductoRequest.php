<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Enums\TipoProducto;
use App\Models\Producto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos generales, descripciones (texto plano), SEO y visibilidad del producto.
 */
class ActualizarProductoRequest extends FormRequest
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
        $producto = $this->route('producto');

        return [
            'nombre' => ['required', 'string', 'max:160'],
            'slug' => ['required', ...array_slice(ReglasCatalogo::slug(180), 1), Rule::unique('productos', 'slug')->ignore($producto instanceof Producto ? $producto->id : null)],
            'tipo' => ['required', Rule::enum(TipoProducto::class)],
            'categoria_producto_id' => ['nullable', 'integer', Rule::exists('categorias_productos', 'id')->whereNull('deleted_at')],
            'impuesto_id' => ['nullable', 'integer', Rule::exists('impuestos', 'id')],
            'precio_incluye_impuestos' => ['boolean'],
            'descripcion_corta' => ReglasCatalogo::textoPlano(300),
            'descripcion' => ReglasCatalogo::textoPlano(10000),
            'instrucciones_cuidado' => ReglasCatalogo::textoPlano(5000),
            'condiciones_envio' => ReglasCatalogo::textoPlano(5000),
            'dias_fabricacion' => ['nullable', 'integer', 'min:0', 'max:365'],
            'requiere_aprobacion_diseno' => ['boolean'],
            'destacado' => ['boolean'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'seo_titulo' => ReglasCatalogo::textoPlano(70),
            'seo_descripcion' => ReglasCatalogo::textoPlano(170),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        $texto = fn (string $campo): ?string => $this->filled($campo) ? str_replace("\r\n", "\n", $this->string($campo)->trim()->toString()) : null;

        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'slug' => $this->string('slug')->toString(),
            'tipo' => $this->enum('tipo', TipoProducto::class),
            'categoria_producto_id' => $this->filled('categoria_producto_id') ? $this->integer('categoria_producto_id') : null,
            'impuesto_id' => $this->filled('impuesto_id') ? $this->integer('impuesto_id') : null,
            'precio_incluye_impuestos' => $this->boolean('precio_incluye_impuestos'),
            'descripcion_corta' => $texto('descripcion_corta'),
            'descripcion' => $texto('descripcion'),
            'instrucciones_cuidado' => $texto('instrucciones_cuidado'),
            'condiciones_envio' => $texto('condiciones_envio'),
            'dias_fabricacion' => $this->filled('dias_fabricacion') ? $this->integer('dias_fabricacion') : null,
            'requiere_aprobacion_diseno' => $this->boolean('requiere_aprobacion_diseno'),
            'destacado' => $this->boolean('destacado'),
            'orden' => $this->integer('orden'),
            'seo_titulo' => $texto('seo_titulo'),
            'seo_descripcion' => $texto('seo_descripcion'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ReglasCatalogo::mensajes();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'categoria_producto_id' => 'categoría',
            'impuesto_id' => 'impuesto',
            'descripcion_corta' => 'descripción corta',
            'descripcion' => 'descripción',
            'instrucciones_cuidado' => 'instrucciones de cuidado',
            'condiciones_envio' => 'condiciones de envío',
            'dias_fabricacion' => 'días de fabricación',
            'seo_titulo' => 'título SEO',
            'seo_descripcion' => 'descripción SEO',
        ];
    }
}
