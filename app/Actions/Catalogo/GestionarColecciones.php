<?php

namespace App\Actions\Catalogo;

use App\Models\Coleccion;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Colecciones comerciales y su lista ordenada de productos.
 */
class GestionarColecciones
{
    public const string DIRECTORIO_IMAGENES = 'catalogo/colecciones';

    public function __construct(
        private readonly GenerarIdentificadores $identificadores,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  array{nombre: string, slug: string|null, descripcion: string|null, orden: int, visible: bool, destacada: bool, seo_titulo: string|null, seo_descripcion: string|null}  $datos
     */
    public function guardar(?Coleccion $coleccion, array $datos, ?UploadedFile $imagen = null, bool $quitarImagen = false): Coleccion
    {
        $coleccion ??= new Coleccion;
        $rutaAnterior = $coleccion->imagen_ruta;
        $rutaNueva = $imagen?->store(self::DIRECTORIO_IMAGENES, 'public');

        try {
            DB::transaction(function () use ($coleccion, $datos, $rutaNueva, $quitarImagen): void {
                $coleccion->fill([
                    'nombre' => $datos['nombre'],
                    'slug' => $datos['slug'] ?? ($coleccion->exists ? $coleccion->slug : $this->identificadores->slug('colecciones', $datos['nombre'])),
                    'descripcion' => $datos['descripcion'],
                    'orden' => $datos['orden'],
                    'visible' => $datos['visible'],
                    'destacada' => $datos['destacada'],
                    'seo_titulo' => $datos['seo_titulo'],
                    'seo_descripcion' => $datos['seo_descripcion'],
                ]);

                if (is_string($rutaNueva)) {
                    $coleccion->imagen_ruta = $rutaNueva;
                } elseif ($quitarImagen) {
                    $coleccion->imagen_ruta = null;
                }

                $coleccion->save();
            });
        } catch (\Throwable $error) {
            if (is_string($rutaNueva)) {
                Storage::disk('public')->delete($rutaNueva);
            }

            throw $error;
        }

        if ($rutaAnterior !== null && $rutaAnterior !== $coleccion->imagen_ruta) {
            Storage::disk('public')->delete($rutaAnterior);
        }

        return $coleccion;
    }

    /**
     * Reemplaza los productos de la colección; el orden es la posición en la lista.
     *
     * @param  list<int>  $productos
     */
    public function sincronizarProductos(Coleccion $coleccion, array $productos): void
    {
        DB::transaction(function () use ($coleccion, $productos): void {
            $anteriores = $coleccion->productos()->orderBy('producto_coleccion.orden')->pluck('productos.id')->map(fn (mixed $id): int => (int) $id)->all();

            $coleccion->productos()->sync(collect(array_values(array_unique($productos)))
                ->mapWithKeys(fn (int $id, int $posicion): array => [$id => ['orden' => $posicion]])
                ->all());

            if ($anteriores !== array_values(array_unique($productos))) {
                $this->auditoria->registrar(
                    accion: 'asignar_productos',
                    modulo: 'catalogo',
                    entidad: $coleccion,
                    valoresAnteriores: ['productos' => $anteriores],
                    valoresNuevos: ['productos' => array_values(array_unique($productos))],
                    descripcion: "Productos de la colección {$coleccion->nombre} actualizados",
                );
            }
        });
    }

    public function eliminar(Coleccion $coleccion): void
    {
        $coleccion->delete();
    }
}
