<?php

namespace App\Actions\Catalogo;

use App\Models\CategoriaProducto;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición y baja lógica de categorías y subcategorías. Evita ciclos en el árbol.
 */
class GestionarCategorias
{
    public const string DIRECTORIO_IMAGENES = 'catalogo/categorias';

    public function __construct(private readonly GenerarIdentificadores $identificadores) {}

    /**
     * @param  array{nombre: string, slug?: string|null, categoria_padre_id?: int|null, descripcion?: string|null, orden?: int|null, visible?: bool, seo_titulo?: string|null, seo_descripcion?: string|null}  $datos
     */
    public function guardar(?CategoriaProducto $categoria, array $datos, ?UploadedFile $imagen = null, bool $quitarImagen = false): CategoriaProducto
    {
        $categoria ??= new CategoriaProducto;
        $padreId = $datos['categoria_padre_id'] ?? null;

        if ($categoria->exists && $padreId !== null) {
            $this->asegurarSinCiclo($categoria, $padreId);
        }

        $slug = ($datos['slug'] ?? null) ?: ($categoria->exists ? $categoria->slug : null);

        $rutaAnterior = $categoria->imagen_ruta;
        $rutaNueva = $imagen?->store(self::DIRECTORIO_IMAGENES, 'public');

        try {
            DB::transaction(function () use ($categoria, $datos, $padreId, $slug, $rutaNueva, $quitarImagen): void {
                $categoria->fill([
                    'nombre' => $datos['nombre'],
                    'slug' => $slug ?? $this->identificadores->slug('categorias_productos', $datos['nombre']),
                    'categoria_padre_id' => $padreId,
                    'descripcion' => $datos['descripcion'] ?? null,
                    'orden' => $datos['orden'] ?? 0,
                    'visible' => $datos['visible'] ?? true,
                    'seo_titulo' => $datos['seo_titulo'] ?? null,
                    'seo_descripcion' => $datos['seo_descripcion'] ?? null,
                ]);

                if (is_string($rutaNueva)) {
                    $categoria->imagen_ruta = $rutaNueva;
                } elseif ($quitarImagen) {
                    $categoria->imagen_ruta = null;
                }

                $categoria->save();
            });
        } catch (\Throwable $error) {
            if (is_string($rutaNueva)) {
                Storage::disk('public')->delete($rutaNueva);
            }

            throw $error;
        }

        if ($rutaAnterior !== null && $rutaAnterior !== $categoria->imagen_ruta) {
            Storage::disk('public')->delete($rutaAnterior);
        }

        return $categoria;
    }

    /**
     * El padre propuesto no puede ser la propia categoría ni ninguna de sus descendientes.
     */
    public function asegurarSinCiclo(CategoriaProducto $categoria, int $padreId): void
    {
        $visitadas = [];
        $actual = $padreId;

        while ($actual !== null) {
            if ($actual === $categoria->id || isset($visitadas[$actual])) {
                throw ValidationException::withMessages([
                    'categoria_padre_id' => 'Una categoría no puede ubicarse dentro de sí misma ni de una de sus subcategorías.',
                ]);
            }

            $visitadas[$actual] = true;
            $siguiente = CategoriaProducto::withTrashed()->whereKey($actual)->value('categoria_padre_id');
            $actual = is_numeric($siguiente) ? (int) $siguiente : null;
        }
    }

    /**
     * Restaura una categoría eliminada. Su categoría padre debe existir; el slug no puede chocar porque la
     * restricción única incluye las eliminadas.
     */
    public function restaurar(CategoriaProducto $categoria): CategoriaProducto
    {
        if (! $categoria->trashed()) {
            return $categoria;
        }

        if ($categoria->categoria_padre_id !== null && ! CategoriaProducto::query()->whereKey($categoria->categoria_padre_id)->exists()) {
            throw ValidationException::withMessages(['categoria' => 'Restaura primero su categoría padre.']);
        }

        DB::transaction(function () use ($categoria): void {
            $categoria->restore();

            app(RegistradorAuditoria::class)->registrar(
                accion: 'restaurar',
                modulo: 'catalogo',
                entidad: $categoria,
                valoresNuevos: ['nombre' => $categoria->nombre, 'slug' => $categoria->slug],
                descripcion: "Categoría restaurada: {$categoria->nombre}",
            );
        });

        return $categoria;
    }

    public function eliminar(CategoriaProducto $categoria): void
    {
        if ($categoria->hijas()->exists()) {
            throw ValidationException::withMessages(['categoria' => 'No es posible eliminar una categoría con subcategorías.']);
        }

        if ($categoria->productos()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['categoria' => 'No es posible eliminar una categoría con productos asignados.']);
        }

        $categoria->delete();
    }
}
