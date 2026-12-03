<?php

namespace App\Actions\Catalogo;

use App\Models\CategoriaProducto;

/**
 * Recorre el árbol de categorías en orden (padres antes que hijas) para listados y selectores.
 */
class ArbolCategorias
{
    /**
     * @return list<array{categoria: CategoriaProducto, profundidad: int, ruta: string}>
     */
    public function recorrer(): array
    {
        $porPadre = [];

        foreach (CategoriaProducto::query()->withCount(['hijas', 'productos'])->orderBy('orden')->orderBy('nombre')->get() as $categoria) {
            $porPadre[$categoria->categoria_padre_id ?? 0][] = $categoria;
        }

        $resultado = [];
        $this->agregar($porPadre, 0, 0, '', $resultado, []);

        return $resultado;
    }

    /**
     * @return list<array{id: int, nombre: string, ruta: string, profundidad: int}>
     */
    public function opciones(): array
    {
        return array_map(fn (array $nodo): array => [
            'id' => $nodo['categoria']->id,
            'nombre' => $nodo['categoria']->nombre,
            'ruta' => $nodo['ruta'],
            'profundidad' => $nodo['profundidad'],
        ], $this->recorrer());
    }

    /**
     * @param  array<int, list<CategoriaProducto>>  $porPadre
     * @param  list<array{categoria: CategoriaProducto, profundidad: int, ruta: string}>  $resultado
     * @param  array<int, true>  $visitadas
     */
    private function agregar(array $porPadre, int $padre, int $profundidad, string $prefijo, array &$resultado, array $visitadas): void
    {
        foreach ($porPadre[$padre] ?? [] as $categoria) {
            if (isset($visitadas[$categoria->id])) {
                continue;
            }

            $ruta = $prefijo === '' ? $categoria->nombre : $prefijo.' › '.$categoria->nombre;
            $resultado[] = ['categoria' => $categoria, 'profundidad' => $profundidad, 'ruta' => $ruta];
            $this->agregar($porPadre, $categoria->id, $profundidad + 1, $ruta, $resultado, $visitadas + [$categoria->id => true]);
        }
    }
}
