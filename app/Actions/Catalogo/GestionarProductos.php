<?php

namespace App\Actions\Catalogo;

use App\Enums\EstadoProducto;
use App\Enums\TipoArticuloInventario;
use App\Enums\TipoProducto;
use App\Models\ArticuloInventario;
use App\Models\ComponentePaquete;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\ValorOpcionPersonalizacion;
use App\Models\VarianteProducto;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición, ciclo de vida (publicar, despublicar, archivar) y duplicado de productos.
 */
class GestionarProductos
{
    public function __construct(
        private readonly GenerarIdentificadores $identificadores,
        private readonly GestionarVariantes $variantes,
        private readonly RegistradorAuditoria $auditoria,
        private readonly GestionarComponentesPaquete $paquetes,
    ) {}

    /**
     * Crea el producto en borrador junto con su variante predeterminada.
     *
     * @param  array{nombre: string, tipo: TipoProducto, categoria_producto_id: int|null, sku: string|null, precio_centavos: int, costo_estimado_centavos: int|null}  $datos
     */
    public function crear(array $datos): Producto
    {
        return DB::transaction(function () use ($datos): Producto {
            $producto = Producto::query()->create([
                'nombre' => $datos['nombre'],
                'slug' => $this->identificadores->slug('productos', $datos['nombre'], longitudMaxima: 180),
                'tipo' => $datos['tipo'],
                'categoria_producto_id' => $datos['categoria_producto_id'],
                'estado' => EstadoProducto::Borrador,
            ]);

            $producto->variantes()->create([
                'sku' => $datos['sku'] ?? $this->identificadores->sku($producto->slug),
                'precio_centavos' => $datos['precio_centavos'],
                'costo_estimado_centavos' => $datos['costo_estimado_centavos'],
                'es_predeterminada' => true,
                'activo' => true,
            ]);

            return $producto;
        });
    }

    /**
     * Datos generales, descripciones, SEO y visibilidad.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Producto $producto, array $datos): Producto
    {
        if (isset($datos['tipo']) && $datos['tipo'] instanceof TipoProducto && $datos['tipo'] !== $producto->tipo) {
            $this->paquetes->validarCambioDeTipo($producto, $datos['tipo']);
        }

        $producto->fill($datos)->save();

        return $producto;
    }

    /**
     * Requiere al menos una variante activa con precio mayor a cero.
     */
    public function publicar(Producto $producto): void
    {
        if ($producto->estado === EstadoProducto::Publicado) {
            return;
        }

        $vendible = $producto->variantes()->where('activo', true)->where('precio_centavos', '>', 0)->exists();

        if (! $vendible) {
            throw ValidationException::withMessages([
                'estado' => 'Para publicar, el producto necesita al menos una variante activa con precio mayor a cero.',
            ]);
        }

        $this->cambiarEstado($producto, EstadoProducto::Publicado, 'publicar', "Producto publicado: {$producto->nombre}");
    }

    public function despublicar(Producto $producto): void
    {
        if ($producto->estado !== EstadoProducto::Publicado) {
            throw ValidationException::withMessages(['estado' => 'Solo se pueden despublicar productos publicados.']);
        }

        $this->cambiarEstado($producto, EstadoProducto::Borrador, 'despublicar', "Producto despublicado: {$producto->nombre}");
    }

    public function archivar(Producto $producto): void
    {
        if ($producto->estado === EstadoProducto::Archivado) {
            return;
        }

        $this->cambiarEstado($producto, EstadoProducto::Archivado, 'archivar', "Producto archivado: {$producto->nombre}");
    }

    /**
     * Copia el producto como borrador: variantes (SKU nuevos, sin existencias), atributos, personalización y colecciones.
     * La multimedia no se copia porque los archivos pertenecen al producto original.
     */
    public function duplicar(Producto $original): Producto
    {
        return DB::transaction(function () use ($original): Producto {
            $nombre = mb_substr('Copia de '.$original->nombre, 0, 160);

            $copia = $original->replicate(['slug', 'estado', 'publicado_en', 'destacado']);
            $copia->fill([
                'nombre' => $nombre,
                'slug' => $this->identificadores->slug('productos', $nombre, longitudMaxima: 180),
                'estado' => EstadoProducto::Borrador,
                'publicado_en' => null,
                'destacado' => false,
            ])->save();

            $copia->atributos()->sync($this->pivoteOrden('atributo_producto', 'atributo_id', $original->id));
            $copia->colecciones()->sync($this->pivoteOrden('producto_coleccion', 'coleccion_id', $original->id));

            $original->variantes()->with('valoresAtributo')->orderBy('orden')->orderBy('id')->each(function (VarianteProducto $variante) use ($copia): void {
                $nueva = $variante->replicate(['sku', 'articulo_inventario_id']);
                $nueva->producto_id = $copia->id;
                $nueva->sku = $this->identificadores->sku($variante->sku);

                if ($variante->articulo_inventario_id !== null) {
                    $nueva->articulo_inventario_id = ArticuloInventario::query()->create([
                        'tipo' => TipoArticuloInventario::VarianteProducto,
                        'unidad_medida_id' => $this->variantes->unidadPiezaId(),
                        'activo' => true,
                    ])->id;
                }

                $nueva->save();
                $nueva->valoresAtributo()->sync($variante->valoresAtributo->modelKeys());
            });

            // Un paquete duplicado conserva sus componentes (mismas variantes y cantidades).
            $original->componentesPaquete()->orderBy('orden')->orderBy('id')->each(fn (ComponentePaquete $componente) => $copia->componentesPaquete()->create([
                'variante_producto_id' => $componente->variante_producto_id,
                'cantidad' => $componente->cantidad,
                'orden' => $componente->orden,
            ]));

            $original->opcionesPersonalizacion()->with('valores')->each(function (OpcionPersonalizacion $opcion) use ($copia): void {
                $nuevaOpcion = $opcion->replicate();
                $nuevaOpcion->producto_id = $copia->id;
                $nuevaOpcion->save();

                $opcion->valores->each(function (ValorOpcionPersonalizacion $valor) use ($nuevaOpcion): void {
                    $nuevoValor = $valor->replicate();
                    $nuevoValor->opcion_personalizacion_id = $nuevaOpcion->id;
                    $nuevoValor->save();
                });
            });

            $this->auditoria->registrar(
                accion: 'duplicar',
                modulo: 'catalogo',
                entidad: $copia,
                valoresNuevos: ['nombre' => $copia->nombre, 'slug' => $copia->slug],
                descripcion: "Producto duplicado de {$original->nombre}",
                contexto: ['producto_original_id' => $original->id],
            );

            return $copia;
        });
    }

    /**
     * @return array<int, array{orden: int}>
     */
    private function pivoteOrden(string $tabla, string $columna, int $productoId): array
    {
        $filas = [];

        foreach (DB::table($tabla)->where('producto_id', $productoId)->get([$columna, 'orden']) as $fila) {
            $filas[(int) $fila->{$columna}] = ['orden' => (int) $fila->orden];
        }

        return $filas;
    }

    private function cambiarEstado(Producto $producto, EstadoProducto $nuevo, string $accion, string $descripcion): void
    {
        DB::transaction(function () use ($producto, $nuevo, $accion, $descripcion): void {
            $anterior = $producto->estado;

            $producto->fill([
                'estado' => $nuevo,
                ...($nuevo === EstadoProducto::Publicado ? ['publicado_en' => now()] : []),
            ])->save();

            $this->auditoria->registrar(
                accion: $accion,
                modulo: 'catalogo',
                entidad: $producto,
                valoresAnteriores: ['estado' => $anterior->value],
                valoresNuevos: ['estado' => $nuevo->value],
                descripcion: $descripcion,
            );
        });
    }
}
