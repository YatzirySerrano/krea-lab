<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\GestionarPedidos;
use App\Enums\DireccionPago;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReservaInventario;
use App\Enums\MetodoIntentoPago;
use App\Enums\TipoPago;
use App\Models\Carrito;
use App\Models\LineaCarrito;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Inventario\ServicioInventario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El cliente vuelve al carrito porque una promoción de su pedido ya no permite pagarlo con ese precio
 * (`PromocionesPedidoTienda::promocionesQueImpidenPagar`). En una transacción con el pedido bloqueado:
 *
 * - Solo si el pedido sigue en borrador, sin cobro registrado, sin intento de pago vivo y sin referencia vigente (una
 *   referencia podría pagarse después y el dinero quedaría en un pedido cancelado).
 * - Cancela el pedido con `GestionarPedidos::cancelar` (libera los usos de promociones y cupones) y libera sus
 *   reservas de existencias.
 * - Devuelve los productos del carrito convertido al carrito activo del cliente, sin el cupón: al verlo se
 *   recalculan precio, promociones vigentes y existencias.
 */
class ReabrirCarritoDePedido
{
    public function __construct(
        private readonly GestionarPedidos $pedidos,
        private readonly GestionarCarrito $carritos,
        private readonly PromocionesPedidoTienda $promociones,
        private readonly ServicioInventario $inventario,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Pedido $pedido, User $usuario): Carrito
    {
        $destino = $this->carritos->carritoDeUsuario($usuario, crear: true);

        if ($destino === null) {
            throw ValidationException::withMessages(['pedido' => 'No se pudo abrir tu carrito.']);
        }

        return DB::transaction(function () use ($pedido, $usuario, $destino): Carrito {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->validar($pedido);

            $this->pedidos->cancelar($pedido, 'El cliente volvió al carrito: una promoción del pedido ya no permitía pagarlo con ese precio.', $usuario);
            $this->inventario->liberarReservas($pedido, EstadoReservaInventario::Liberada, 'El cliente volvió al carrito');

            $origen = Carrito::query()->where('pedido_id', $pedido->id)->first();
            Carrito::query()->whereKey($destino->id)->lockForUpdate()->first();
            $copiadas = $origen === null ? 0 : $this->copiarLineas($origen, $destino);
            $destino->forceFill(['ultima_actividad_en' => CarbonImmutable::now()])->save();

            $this->auditoria->registrar('reabrir_carrito', 'tienda', $pedido, ['estado' => EstadoPedido::Borrador->value], ['estado' => EstadoPedido::Cancelado->value, 'lineas_devueltas' => $copiadas], "Pedido {$pedido->folio} cancelado por el cliente para volver al carrito", usuario: $usuario);

            return $destino;
        });
    }

    /**
     * @throws ValidationException
     */
    private function validar(Pedido $pedido): void
    {
        if (! GestionarPedidos::esDeCheckout($pedido) || $pedido->estado !== EstadoPedido::Borrador) {
            throw ValidationException::withMessages(['pedido' => 'Este pedido ya no puede regresar al carrito.']);
        }

        if ($this->promociones->promocionesQueImpidenPagar($pedido) === []) {
            throw ValidationException::withMessages(['pedido' => 'Las promociones de este pedido siguen vigentes: puedes pagarlo con el precio mostrado.']);
        }

        $cobrado = Pago::query()->where('pedido_id', $pedido->id)->where('tipo', TipoPago::CobroCliente)->where('direccion', DireccionPago::Entrada)->where('estado', EstadoPago::Registrado)->exists();
        $vivo = $pedido->intentosPago()
            ->where(fn ($q) => $q
                ->where('estado', EstadoIntentoPago::Completado)
                ->orWhere(fn ($q) => $q->whereIn('estado', [EstadoIntentoPago::Pendiente->value, EstadoIntentoPago::RequiereAutenticacion->value])
                    ->where(fn ($q) => $q
                        ->where('created_at', '>', CarbonImmutable::now()->subMinutes(IniciarPagoPedido::MINUTOS_EN_CURSO))
                        ->orWhere(fn ($q) => $q->whereIn('metodo', [MetodoIntentoPago::Tienda->value, MetodoIntentoPago::Spei->value])->where('vence_en', '>', CarbonImmutable::now())))))
            ->exists();

        if ($cobrado || $vivo) {
            throw ValidationException::withMessages(['pedido' => 'Este pedido tiene un pago registrado o en proceso, así que no puede regresar al carrito. Si necesitas cancelarlo, contáctanos.']);
        }
    }

    private function copiarLineas(Carrito $origen, Carrito $destino): int
    {
        $copiadas = 0;

        foreach ($origen->lineas()->get() as $linea) {
            $existente = LineaCarrito::query()
                ->where('carrito_id', $destino->id)
                ->where('variante_producto_id', $linea->variante_producto_id)
                ->where('huella_personalizacion', $linea->huella_personalizacion)
                ->first();

            if ($existente !== null) {
                $existente->forceFill(['cantidad' => min(GestionarCarrito::cantidadMaxima(), $existente->cantidad + $linea->cantidad)])->save();
                $copiadas++;

                continue;
            }

            if (LineaCarrito::query()->where('carrito_id', $destino->id)->count() >= GestionarCarrito::lineasMaximas()) {
                continue;
            }

            LineaCarrito::query()->forceCreate([
                'carrito_id' => $destino->id,
                'variante_producto_id' => $linea->variante_producto_id,
                'cantidad' => $linea->cantidad,
                'personalizacion' => $linea->personalizacion,
                'huella_personalizacion' => $linea->huella_personalizacion,
            ]);
            $copiadas++;
        }

        return $copiadas;
    }
}
