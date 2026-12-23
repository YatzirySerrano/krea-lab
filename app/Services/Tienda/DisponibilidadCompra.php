<?php

namespace App\Services\Tienda;

use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Models\ArticuloInventario;
use App\Models\ComponentePaquete;
use App\Models\VarianteProducto;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;

/**
 * Cuánto se puede comprar de una variante en la tienda y qué existencias hay que apartar.
 *
 * - Productos terminados con inventario controlado: el disponible para reservar del almacén predeterminado
 *   (`cantidad − cantidad_reservada`).
 * - Paquetes: por componentes, mínimo de ⌊disponible del componente / cantidad por paquete⌋ (componentes sin
 *   inventario no limitan; un componente inactivo deja el paquete en 0).
 * - Fabricados bajo pedido, personalizables, servicios y variantes sin inventario: sin límite por existencias.
 *
 * @phpstan-type Requerimiento array{articulo: ArticuloInventario, cantidad: string}
 */
class DisponibilidadCompra
{
    public function __construct(private readonly ServicioInventario $inventario) {}

    /**
     * Unidades comprables; `null` = sin límite por existencias.
     */
    public function maximo(VarianteProducto $variante): ?int
    {
        $variante->loadMissing('producto', 'articulo');
        $producto = $variante->producto;

        if ($producto->tipo->esPaquete()) {
            return $this->maximoPaquete($variante);
        }

        if (! $this->controlaExistencias($variante) || $variante->articulo === null) {
            return null;
        }

        return $this->unidades($this->inventario->disponibleParaReserva($variante->articulo), '1');
    }

    /**
     * Artículos de inventario y cantidades que hay que apartar para vender `$cantidad` piezas de la variante.
     *
     * @return list<Requerimiento>
     */
    public function requerimientos(VarianteProducto $variante, string $cantidad): array
    {
        $variante->loadMissing('producto', 'articulo');

        if ($variante->producto->tipo->esPaquete()) {
            $requerimientos = [];

            foreach ($this->componentes($variante) as $componente) {
                $componenteVariante = $componente->variante;

                if ($componenteVariante?->articulo !== null && $this->controlaExistencias($componenteVariante)) {
                    $requerimientos[] = [
                        'articulo' => $componenteVariante->articulo,
                        'cantidad' => Decimal::multiplicar($cantidad, Decimal::normalizar($componente->cantidad), Decimal::ESCALA_CANTIDAD),
                    ];
                }
            }

            return $requerimientos;
        }

        if (! $this->controlaExistencias($variante) || $variante->articulo === null) {
            return [];
        }

        return [['articulo' => $variante->articulo, 'cantidad' => Decimal::normalizar($cantidad)]];
    }

    /**
     * Los productos fabricados bajo pedido (o personalizables, o servicios) no se limitan por existencias.
     */
    public function controlaExistencias(VarianteProducto $variante): bool
    {
        $variante->loadMissing('producto');

        return $variante->articulo_inventario_id !== null
            && ! in_array($variante->producto->tipo, [TipoProducto::BajoPedido, TipoProducto::Personalizable, TipoProducto::Servicio], true);
    }

    private function maximoPaquete(VarianteProducto $variante): ?int
    {
        $maximo = null;

        foreach ($this->componentes($variante) as $componente) {
            $componenteVariante = $componente->variante;
            $activo = $componenteVariante !== null && ! $componenteVariante->trashed() && $componenteVariante->activo
                && $componenteVariante->producto->estado !== EstadoProducto::Archivado;

            if (! $activo) {
                return 0;
            }

            if ($componenteVariante->articulo === null || ! $this->controlaExistencias($componenteVariante)) {
                continue;
            }

            $posibles = $this->unidades($this->inventario->disponibleParaReserva($componenteVariante->articulo), Decimal::normalizar($componente->cantidad));
            $maximo = $maximo === null ? $posibles : min($maximo, $posibles);
        }

        return $maximo;
    }

    /**
     * @return iterable<ComponentePaquete>
     */
    private function componentes(VarianteProducto $variante): iterable
    {
        return $variante->producto->componentesPaquete()
            ->with(['variante' => fn ($q) => $q->withTrashed()->with(['producto', 'articulo'])])
            ->orderBy('orden')
            ->orderBy('id')
            ->get();
    }

    private function unidades(string $disponible, string $porUnidad): int
    {
        if (Decimal::comparar($disponible, '0') <= 0 || ! Decimal::esPositivo($porUnidad)) {
            return 0;
        }

        return (int) Decimal::dividir($disponible, $porUnidad, 0);
    }
}
