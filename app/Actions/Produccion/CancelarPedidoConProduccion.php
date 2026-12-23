<?php

namespace App\Actions\Produccion;

use App\Actions\Comercial\GestionarPedidos;
use App\Enums\EstadoOrdenProduccion;
use App\Models\OrdenProduccion;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancela un pedido junto con sus órdenes de producción activas (FINANCIAL_SCENARIOS E07-B), en una transacción:
 * primero las OP (las que están en proceso exigen `produccion.ordenes.cancelar_en_proceso` y dejan su material
 * como merma) y después el pedido con `GestionarPedidos::cancelar`. Ninguna fila financiera nace de esto.
 */
class CancelarPedidoConProduccion
{
    public function __construct(
        private readonly GestionarOrdenesProduccion $ordenes,
        private readonly GestionarPedidos $pedidos,
    ) {}

    /**
     * @throws ValidationException
     */
    /**
     * @param  array{total_centavos: int, impuesto?: mixed}|null  $cargoCancelacion
     *
     * @throws ValidationException
     */
    public function ejecutar(Pedido $pedido, string $motivo, User $usuario, ?array $cargoCancelacion = null, ?string $claveIdempotencia = null): Pedido
    {
        return DB::transaction(function () use ($pedido, $motivo, $usuario, $cargoCancelacion, $claveIdempotencia): Pedido {
            $activas = OrdenProduccion::query()
                ->where('pedido_id', $pedido->id)
                ->whereIn('estado', array_map(fn (EstadoOrdenProduccion $e): string => $e->value, EstadoOrdenProduccion::activos()))
                ->get();

            foreach ($activas as $orden) {
                if ($orden->estado === EstadoOrdenProduccion::ControlCalidad) {
                    throw ValidationException::withMessages(['pedido' => "La orden {$orden->folio} está en control de calidad: termínala o recházala antes de cancelar el pedido."]);
                }

                $this->ordenes->cancelar($orden, "Pedido cancelado: {$motivo}", $usuario);
            }

            return $this->pedidos->cancelar($pedido, $motivo, $usuario, $cargoCancelacion, $claveIdempotencia);
        });
    }
}
