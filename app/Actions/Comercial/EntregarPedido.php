<?php

namespace App\Actions\Comercial;

use App\Enums\EstadoEntregaPedido;
use App\Enums\EstadoPedido;
use App\Models\Almacen;
use App\Models\LineaPedido;
use App\Models\LineaVenta;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Venta;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Entrega total o parcial de un pedido confirmado. Reconoce la venta solo por lo entregado (§3): la entrega
 * parcial reconoce la parte proporcional de cada línea (half-up) y la última entrega toma el remanente exacto, de
 * modo que Σ ventas de la línea = importes de la línea. El resto del cobro sigue como anticipo.
 *
 * Idempotente: la misma `claveIdempotencia` devuelve la venta ya creada sin duplicar venta ni salidas de
 * inventario; entregar más de lo pendiente se rechaza con la fila del pedido bloqueada.
 */
class EntregarPedido
{
    public function __construct(
        private readonly ReconocerVenta $reconocer,
        private readonly RegistrarEventoPedido $eventos,
        private readonly ActualizarEstadoPagoPedido $estadoPago,
    ) {}

    /**
     * @param  array<int, string>|null  $cantidades  Cantidad a entregar por id de línea; null = todo lo pendiente.
     *
     * @throws ValidationException
     */
    public function ejecutar(
        Pedido $pedido,
        User $usuario,
        string $claveIdempotencia,
        ?array $cantidades = null,
        ?Almacen $almacen = null,
        ?CarbonInterface $fecha = null,
        ?CarbonInterface $fechaVencimiento = null,
    ): Venta {
        $claveVenta = "pedido:{$pedido->id}:entrega:{$claveIdempotencia}";

        if (($existente = Venta::query()->where('clave_idempotencia', $claveVenta)->first()) !== null) {
            return $existente;
        }

        return DB::transaction(function () use ($pedido, $usuario, $claveVenta, $cantidades, $almacen, $fecha, $fechaVencimiento): Venta {
            $fecha ??= CarbonImmutable::now();

            /** @var Pedido $pedido */
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (($existente = Venta::query()->where('clave_idempotencia', $claveVenta)->first()) !== null) {
                return $existente;
            }

            if ($pedido->estado !== EstadoPedido::Confirmado) {
                throw ValidationException::withMessages(['estado' => 'Solo se entregan pedidos confirmados.']);
            }

            $lineas = $pedido->lineas()->orderBy('orden')->orderBy('id')->lockForUpdate()->get();
            $porReconocer = [];

            foreach ($lineas as $linea) {
                $pendiente = Decimal::restar(Decimal::normalizar($linea->cantidad), Decimal::normalizar($linea->cantidad_entregada));
                $entregar = $cantidades === null ? $pendiente : Decimal::normalizar($cantidades[$linea->id] ?? '0');

                if (Decimal::comparar($entregar, '0') < 0 || Decimal::comparar($entregar, $pendiente) > 0) {
                    throw ValidationException::withMessages(["cantidades.{$linea->id}" => "La cantidad a entregar de «{$linea->descripcion}» excede lo pendiente ({$pendiente})."]);
                }

                if (! Decimal::esPositivo($entregar)) {
                    continue;
                }

                $porReconocer[] = $this->proporcion($linea, $entregar, Decimal::comparar($entregar, $pendiente) === 0);
                $linea->forceFill(['cantidad_entregada' => Decimal::sumar(Decimal::normalizar($linea->cantidad_entregada), $entregar)])->save();
            }

            if ($porReconocer === []) {
                throw ValidationException::withMessages(['cantidades' => 'Indica al menos una cantidad a entregar.']);
            }

            $venta = $this->reconocer->ejecutar(
                $porReconocer, $pedido->canal, $fecha, $claveVenta, $usuario, $pedido, $pedido->cliente, $almacen, $fechaVencimiento,
            );

            $completo = $lineas->every(fn (LineaPedido $l): bool => Decimal::comparar(Decimal::normalizar($l->cantidad_entregada), Decimal::normalizar($l->cantidad)) === 0);
            $entrega = $completo ? EstadoEntregaPedido::Entregado : EstadoEntregaPedido::Parcial;
            $anteriorEntrega = $pedido->estado_entrega;
            $anteriorEntrega->asegurarTransicionA($entrega, 'estado_entrega');

            $cambios = ['estado_entrega' => $entrega];

            if ($completo) {
                $pedido->estado->asegurarTransicionA(EstadoPedido::Completado);
                $cambios += ['estado' => EstadoPedido::Completado, 'entregado_en' => $fecha];
            }

            $pedido->forceFill($cambios)->save();

            $this->eventos->ejecutar(
                $pedido, 'entrega', ($completo ? 'Entrega total' : 'Entrega parcial')." — venta {$venta->folio}", $usuario,
                'entrega', $anteriorEntrega->value, $entrega->value, ['venta_id' => $venta->id],
            );

            if ($completo) {
                $this->eventos->ejecutar($pedido, 'estado', 'Pedido completado', $usuario, 'general', EstadoPedido::Confirmado->value, EstadoPedido::Completado->value);
            }

            $this->estadoPago->ejecutar($pedido, $usuario);

            return $venta;
        });
    }

    /**
     * Importes de la parte entregada. La última entrega de la línea toma el remanente exacto.
     *
     * @return array<string, mixed>
     */
    private function proporcion(LineaPedido $linea, string $cantidad, bool $esUltima): array
    {
        $base = [
            'linea_pedido_id' => $linea->id,
            'variante_producto_id' => $linea->variante_producto_id,
            'concepto' => $linea->concepto,
            'descripcion' => $linea->descripcion,
            'sku' => $linea->sku,
            'cantidad' => $cantidad,
            'precio_unitario_centavos' => $linea->precio_unitario_centavos,
            'impuesto_id' => $linea->impuesto_id,
            'tasa_impuesto' => $linea->tasa_impuesto,
            'costo_unitario_estimado_centavos' => $linea->costo_unitario_estimado_centavos,
        ];

        if ($esUltima) {
            $previas = LineaVenta::query()->where('linea_pedido_id', $linea->id)->get();
            $subtotal = $linea->subtotal_centavos - (int) $previas->sum('subtotal_centavos');
            $descuento = $linea->descuento_centavos - (int) $previas->sum('descuento_centavos');
            $total = $linea->total_centavos - (int) $previas->sum('total_centavos');
        } else {
            $factor = Decimal::dividir($cantidad, Decimal::normalizar($linea->cantidad), 10);
            $subtotal = Decimal::redondearEntero(Decimal::multiplicar((string) $linea->subtotal_centavos, $factor, 10));
            $descuento = Decimal::redondearEntero(Decimal::multiplicar((string) $linea->descuento_centavos, $factor, 10));
            $total = Decimal::redondearEntero(Decimal::multiplicar((string) $linea->total_centavos, $factor, 10));
        }

        return [
            ...$base,
            'subtotal_centavos' => $subtotal,
            'descuento_centavos' => $descuento,
            'importe_bruto_centavos' => $subtotal + $descuento,
            'impuesto_centavos' => $total - $subtotal,
            'total_centavos' => $total,
        ];
    }
}
