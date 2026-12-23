<?php

namespace App\Actions\Tienda;

use App\Enums\EstadoReservaInventario;
use App\Models\LineaPedido;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Models\VarianteProducto;
use App\Services\Inventario\ServicioInventario;
use App\Services\Tienda\DisponibilidadCompra;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aparta las existencias de un pedido de la tienda al iniciar el pago. Si el pedido ya tiene reservas vigentes solo
 * amplía su vencimiento; si vencieron, vuelve a reservar (y falla si ya no hay existencias). Todo o nada.
 */
class ReservarExistenciasPedido
{
    public function __construct(
        private readonly ServicioInventario $inventario,
        private readonly DisponibilidadCompra $disponibilidad,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Pedido $pedido, ?CarbonInterface $venceEn): void
    {
        $vigentes = ReservaInventario::query()->where('pedido_id', $pedido->id)->whereIn('estado', EstadoReservaInventario::vigentes())->exists();

        if ($vigentes) {
            if ($venceEn !== null) {
                $this->inventario->extenderReservas($pedido, $venceEn);
            }

            return;
        }

        DB::transaction(function () use ($pedido, $venceEn): void {
            $lineas = $pedido->lineas()->whereNotNull('variante_producto_id')->orderBy('orden')->orderBy('id')->get();

            foreach ($lineas as $linea) {
                /** @var LineaPedido $linea */
                $variante = VarianteProducto::query()->withTrashed()->with(['producto', 'articulo'])->findOrFail($linea->variante_producto_id);

                foreach ($this->disponibilidad->requerimientos($variante, $linea->cantidad) as $requerimiento) {
                    try {
                        $this->inventario->reservar($pedido, $requerimiento['articulo'], $requerimiento['cantidad'], $venceEn, $linea);
                    } catch (ValidationException) {
                        throw ValidationException::withMessages([
                            'existencias' => "Ya no hay existencias suficientes de «{$linea->descripcion}». Ajusta tu carrito.",
                        ]);
                    }
                }
            }
        });
    }
}
