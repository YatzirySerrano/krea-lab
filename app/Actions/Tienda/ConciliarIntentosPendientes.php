<?php

namespace App\Actions\Tienda;

use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReservaInventario;
use App\Models\ConfiguracionPasarela;
use App\Models\IntentoPago;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Services\Inventario\ServicioInventario;
use App\Services\Pagos\DiscrepanciaPagoPasarela;
use App\Services\Pagos\ErrorPasarela;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Conciliación programada (docs/OPENPAY.md §9.3 paso 7) y liberación de reservas.
 *
 * - `conciliar()`: re-consulta los intentos `pendiente`/`requiere_autenticacion` por si se perdió un webhook.
 *   Una referencia vencida que la pasarela aún no reporta pagada queda `expirado` localmente (la pasarela no expira
 *   con fecha exacta; si después llega el pago se aplica igual, porque `expirado → completado` está permitido).
 * - `liberarReservasVencidas()`: antes de liberar, concilia los intentos del pedido; si sigue sin pago, las reservas
 *   activas pasan a `expirada`. También libera reservas que quedaron de pedidos ya completados o cancelados.
 *   Las reservas de un pedido ya confirmado no se expiran.
 * - Los usos `reservado` de promociones y cupones se resuelven en todos los estados del pedido: cancelado → se
 *   liberan; confirmado o completado → se aplican; borrador sin pago confirmado y sin nada vigente (reserva de
 *   existencias activa, intento pendiente no vencido, o pedido / último intento más recientes que `minutos_reserva`)
 *   → se liberan.
 */
class ConciliarIntentosPendientes
{
    public function __construct(
        private readonly ConfirmarIntentoPago $confirmar,
        private readonly ServicioInventario $inventario,
        private readonly PromocionesPedidoTienda $promociones,
    ) {}

    /**
     * @return array{revisados: int, completados: int, errores: int}
     */
    public function conciliar(?int $pedidoId = null): array
    {
        $intentos = IntentoPago::query()
            ->whereIn('estado', [EstadoIntentoPago::Pendiente->value, EstadoIntentoPago::RequiereAutenticacion->value])
            ->when($pedidoId !== null, fn ($q) => $q->where('pedido_id', $pedidoId))
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(35))
            ->orderBy('id')
            ->get();

        $resultado = ['revisados' => 0, 'completados' => 0, 'errores' => 0];

        foreach ($intentos as $intento) {
            $resultado['revisados']++;

            try {
                $this->confirmar->ejecutar($intento);
            } catch (ErrorPasarela|DiscrepanciaPagoPasarela|ValidationException $excepcion) {
                $resultado['errores']++;
                Log::warning('Conciliación de pagos: intento no confirmado', ['intento' => $intento->uuid, 'motivo' => $excepcion::class]);

                continue;
            }

            $intento->refresh();

            if ($intento->estado === EstadoIntentoPago::Completado) {
                $resultado['completados']++;

                continue;
            }

            $vencido = $intento->vence_en !== null
                ? $intento->vence_en->isPast()
                : $intento->created_at?->lt(CarbonImmutable::now()->subMinutes(30 + 24 * 60));

            if ($vencido && in_array($intento->estado, [EstadoIntentoPago::Pendiente, EstadoIntentoPago::RequiereAutenticacion], true)) {
                $intento->forceFill(['estado' => EstadoIntentoPago::Expirado])->save();
            }
        }

        return $resultado;
    }

    /**
     * @return int Reservas liberadas.
     */
    public function liberarReservasVencidas(): int
    {
        $liberadas = 0;

        foreach ($this->inventario->pedidosConReservasVencidas() as $pedidoId) {
            $this->conciliar($pedidoId);
            $pedido = Pedido::query()->find($pedidoId);

            // Un pedido confirmado (con su pago o confirmado en el ERP con cobro) conserva sus reservas.
            if ($pedido === null || $pedido->estado !== EstadoPedido::Borrador || $pedido->intentosPago()->where('estado', EstadoIntentoPago::Completado)->exists()) {
                continue;
            }

            $liberadas += $this->inventario->liberarReservas($pedido, EstadoReservaInventario::Expirada, 'Venció sin pago confirmado', soloActivas: true);
        }

        $cerrados = ReservaInventario::query()
            ->whereIn('estado', EstadoReservaInventario::vigentes())
            ->whereHas('pedido', fn ($q) => $q->whereIn('estado', [EstadoPedido::Completado->value, EstadoPedido::Cancelado->value]))
            ->distinct()
            ->pluck('pedido_id');

        foreach (Pedido::query()->whereKey($cerrados->all())->get() as $pedido) {
            $liberadas += $this->inventario->liberarReservas($pedido, EstadoReservaInventario::Liberada, "Pedido {$pedido->estado->etiqueta()}");
        }

        $this->liberarPromocionesVencidas();

        return $liberadas;
    }

    /**
     * @return int Filas de usos de promoción y cupón liberadas o aplicadas.
     */
    public function liberarPromocionesVencidas(): int
    {
        $liberadas = 0;
        $limite = CarbonImmutable::now()->subMinutes(ConfiguracionPasarela::vigente()->minutosReserva());

        foreach ($this->promociones->pedidosConUsosReservados() as $pedidoId) {
            $pedido = Pedido::query()->find($pedidoId);

            if ($pedido === null) {
                continue;
            }

            if ($pedido->estado === EstadoPedido::Cancelado) {
                $liberadas += $this->promociones->revertir($pedido, 'pedido cancelado');

                continue;
            }

            // Pedido ya en firme (confirmado o completado): sus usos se aplican, nunca quedan apartados para siempre.
            if ($pedido->estado !== EstadoPedido::Borrador) {
                $liberadas += $this->promociones->confirmar($pedido);

                continue;
            }

            if ($pedido->created_at?->gt($limite)) {
                continue;
            }

            $this->conciliar($pedidoId);

            $vigente = $pedido->intentosPago()->where('estado', EstadoIntentoPago::Completado)->exists()
                || ReservaInventario::query()->where('pedido_id', $pedidoId)->where('estado', EstadoReservaInventario::Activa)->exists()
                || $pedido->intentosPago()->where('created_at', '>', $limite)->exists()
                || $pedido->intentosPago()
                    ->whereIn('estado', [EstadoIntentoPago::Pendiente->value, EstadoIntentoPago::RequiereAutenticacion->value])
                    ->where('vence_en', '>', CarbonImmutable::now())
                    ->exists();

            if (! $vigente) {
                $liberadas += $this->promociones->revertir($pedido, 'venció sin pago confirmado');
            }
        }

        return $liberadas;
    }
}
