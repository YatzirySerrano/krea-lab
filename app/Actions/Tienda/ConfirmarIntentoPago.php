<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Enums\DireccionPago;
use App\Enums\EstadoCargoPasarela;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoIntentoPago;
use App\Enums\MetodoPago;
use App\Enums\TipoPago;
use App\Models\ConfiguracionPasarela;
use App\Models\CuentaFinanciera;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Inventario\ServicioInventario;
use App\Services\Pagos\DiscrepanciaPagoPasarela;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\ResultadoCargo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Única ruta por la que un intento cambia de estado según la pasarela (docs/OPENPAY.md §9.3 paso 5).
 *
 * 1. Siempre consulta el cargo con la llave privada (`obtenerCargo`); nunca confía en la redirección ni en el cuerpo
 *    del webhook. Sin id de cargo, lo busca por `order_id`.
 * 2. Verifica `order_id`, monto (en centavos) y moneda contra el intento; cualquier diferencia lanza
 *    `DiscrepanciaPagoPasarela` y no aplica nada.
 * 3. Aplica la transición con el intento bloqueado, solo hacia adelante. Solo `completed` registra el cobro
 *    (`RegistrarCobroCliente`, idempotente por `intento_pago_id` y `{pasarela}:{uuid}`), confirma el pedido, registra
 *    como `aplicado` el uso de sus promociones y cupones y fija sus reservas.
 *
 * Un segundo cobro completo del mismo pedido (p. ej. un intento expirado que el banco autorizó tarde) se registra
 * igual —el dinero entró— y queda como saldo a favor, con evento del pedido y auditoría `cobro_duplicado` para que el
 * ERP lo reembolse.
 *
 * Reembolsos y contracargos no cambian el intento: se devuelven en el resultado para que quien llama los marque para
 * conciliación manual (los reembolsos se registran con `ReembolsarPagoEnPasarela`).
 */
class ConfirmarIntentoPago
{
    /**
     * Transiciones permitidas del intento (solo hacia adelante).
     *
     * @var array<string, list<EstadoIntentoPago>>
     */
    private const array TRANSICIONES = [
        'pendiente' => [EstadoIntentoPago::RequiereAutenticacion, EstadoIntentoPago::Completado, EstadoIntentoPago::Fallido, EstadoIntentoPago::Cancelado, EstadoIntentoPago::Expirado],
        'requiere_autenticacion' => [EstadoIntentoPago::Completado, EstadoIntentoPago::Fallido, EstadoIntentoPago::Cancelado, EstadoIntentoPago::Expirado],
        'expirado' => [EstadoIntentoPago::Completado, EstadoIntentoPago::Fallido, EstadoIntentoPago::Cancelado],
        'completado' => [],
        'fallido' => [],
        'cancelado' => [],
    ];

    public function __construct(
        private readonly PasarelaPagos $pasarela,
        private readonly RegistrarCobroCliente $cobros,
        private readonly GestionarPedidos $pedidos,
        private readonly RegistrarEventoPedido $eventos,
        private readonly ServicioInventario $inventario,
        private readonly ReservarExistenciasPedido $reservas,
        private readonly RegistradorAuditoria $auditoria,
        private readonly PromocionesPedidoTienda $promociones,
    ) {}

    /**
     * @return ResultadoCargo|null El cargo consultado, o null si aún no existe en la pasarela.
     *
     * @throws ErrorPasarela
     * @throws DiscrepanciaPagoPasarela
     * @throws ValidationException
     */
    public function ejecutar(IntentoPago $intento): ?ResultadoCargo
    {
        if ($intento->pasarela->value !== $this->pasarela->nombre()) {
            throw new ErrorPasarela("El intento {$intento->uuid} pertenece a otra pasarela ({$intento->pasarela->value}).");
        }

        $cargo = $intento->id_cargo_pasarela !== null
            ? $this->pasarela->obtenerCargo($intento->id_cargo_pasarela)
            : $this->pasarela->buscarCargoPorOrden($intento->orden_id_pasarela);

        if ($cargo === null) {
            return null;
        }

        $this->verificar($intento, $cargo);
        $this->aplicar($intento, $cargo);

        return $cargo;
    }

    /**
     * @throws DiscrepanciaPagoPasarela
     */
    private function verificar(IntentoPago $intento, ResultadoCargo $cargo): void
    {
        $diferencias = [];

        if ($cargo->ordenId !== $intento->orden_id_pasarela) {
            $diferencias[] = 'order_id';
        }

        if ($cargo->montoCentavos !== $intento->monto_centavos) {
            $diferencias[] = 'monto';
        }

        if ($cargo->moneda !== $intento->moneda) {
            $diferencias[] = 'moneda';
        }

        if ($intento->id_cargo_pasarela !== null && $cargo->idCargoPasarela !== $intento->id_cargo_pasarela) {
            $diferencias[] = 'id del cargo';
        }

        if ($diferencias !== []) {
            throw new DiscrepanciaPagoPasarela('El cargo '.$cargo->idCargoPasarela.' no coincide con el intento '.$intento->uuid.': '.implode(', ', $diferencias).'.');
        }
    }

    private function aplicar(IntentoPago $intento, ResultadoCargo $cargo): void
    {
        $destino = match ($cargo->estado) {
            EstadoCargoPasarela::Completado => EstadoIntentoPago::Completado,
            EstadoCargoPasarela::PendienteCargo => EstadoIntentoPago::RequiereAutenticacion,
            EstadoCargoPasarela::EnProgreso => EstadoIntentoPago::Pendiente,
            EstadoCargoPasarela::Fallido => EstadoIntentoPago::Fallido,
            EstadoCargoPasarela::Cancelado => EstadoIntentoPago::Cancelado,
            default => null,
        };

        DB::transaction(function () use ($intento, $cargo, $destino): void {
            /** @var IntentoPago $intento */
            $intento = IntentoPago::query()->whereKey($intento->id)->lockForUpdate()->firstOrFail();
            $cambios = array_filter([
                'id_cargo_pasarela' => $intento->id_cargo_pasarela ?? $cargo->idCargoPasarela,
                'codigo_error' => $cargo->codigoError ?? $intento->codigo_error,
            ], fn (?string $valor): bool => $valor !== null);

            if ($destino !== null && $destino !== $intento->estado && in_array($destino, self::TRANSICIONES[$intento->estado->value], true)) {
                $cambios['estado'] = $destino;

                if ($destino === EstadoIntentoPago::Completado) {
                    $cambios['confirmado_en'] = CarbonImmutable::now();
                }
            }

            $intento->forceFill($cambios);

            if (! $intento->isDirty()) {
                return;
            }

            $anterior = $intento->getOriginal('estado');
            $intento->save();

            if ($intento->wasChanged('estado')) {
                $this->auditoria->registrar(
                    'transicion_pago', 'tienda', $intento,
                    ['estado' => $anterior instanceof EstadoIntentoPago ? $anterior->value : $anterior],
                    ['estado' => $intento->estado->value, 'id_cargo_pasarela' => $intento->id_cargo_pasarela],
                    "Intento de pago {$intento->orden_id_pasarela}: {$intento->estado->etiqueta()}",
                );
            }

            if ($intento->wasChanged('estado') && $intento->estado === EstadoIntentoPago::Completado) {
                $this->registrarCobro($intento);
            }
        });
    }

    /**
     * @throws ValidationException
     */
    private function registrarCobro(IntentoPago $intento): void
    {
        $configuracion = ConfiguracionPasarela::vigente();
        $cuenta = $configuracion->cuenta_financiera_id !== null ? CuentaFinanciera::query()->find($configuracion->cuenta_financiera_id) : null;

        if ($cuenta === null) {
            throw ValidationException::withMessages(['cuenta_financiera_id' => 'Configura en el ERP la cuenta financiera que recibe los pagos en línea.']);
        }

        /** @var Pedido $pedido */
        $pedido = Pedido::query()->with('cliente.usuario')->findOrFail($intento->pedido_id);
        $cobroPrevio = Pago::query()
            ->where('pedido_id', $pedido->id)
            ->where('tipo', TipoPago::CobroCliente)
            ->where('direccion', DireccionPago::Entrada)
            ->where('estado', EstadoPago::Registrado)
            ->where(fn ($q) => $q->whereNull('intento_pago_id')->orWhere('intento_pago_id', '!=', $intento->id))
            ->first();

        $pago = $this->cobros->ejecutar(
            cuenta: $cuenta,
            metodo: match ($intento->metodo) {
                MetodoIntentoPago::Tarjeta => MetodoPago::Tarjeta,
                MetodoIntentoPago::Tienda => MetodoPago::Tienda,
                MetodoIntentoPago::Spei => MetodoPago::Spei,
            },
            montoCentavos: $intento->monto_centavos,
            fecha: CarbonImmutable::now(),
            claveIdempotencia: $intento->pasarela->value.':'.$intento->uuid,
            pedido: $pedido,
            intentoPago: $intento,
            referencia: $intento->id_cargo_pasarela,
        );

        $pedido->refresh();

        if ($cobroPrevio !== null) {
            $this->eventos->ejecutar($pedido, 'pago', "Cobro duplicado: el intento {$intento->orden_id_pasarela} se pagó después de otro cobro ({$cobroPrevio->folio}). El importe queda como saldo a favor del cliente: reembólsalo.", datos: ['pago_id' => $pago->id, 'cobro_previo_id' => $cobroPrevio->id]);
            $this->auditoria->registrar('cobro_duplicado', 'tienda', $intento, [], ['pago' => $pago->folio, 'cobro_previo' => $cobroPrevio->folio, 'monto_centavos' => $intento->monto_centavos], "Cobro duplicado del pedido {$pedido->folio}");
        }

        if ($pedido->estado === EstadoPedido::Cancelado) {
            $this->eventos->ejecutar($pedido, 'pago', "Pago {$intento->orden_id_pasarela} recibido después de cancelar el pedido: queda como saldo a favor (reembolsar o reactivar).");

            return;
        }

        $comprador = $pedido->cliente->usuario ?? User::query()->find($pedido->creado_por);

        if ($pedido->estado === EstadoPedido::Borrador && $comprador !== null && GestionarPedidos::esDeCheckout($pedido)) {
            // Confirma el pedido y, en la misma transacción, aplica sus promociones y fija sus reservas.
            $this->pedidos->confirmar($pedido, $comprador);

            return;
        }

        if ($pedido->estado === EstadoPedido::Borrador && $comprador !== null) {
            $this->pedidos->confirmar($pedido, $comprador);
        }

        // Pedido ya confirmado (o sin checkout): los usos de promociones y cupones pasan a `aplicado`.
        $this->promociones->confirmar($pedido);

        try {
            $this->reservas->ejecutar($pedido, null);
            $this->inventario->confirmarReservas($pedido);
        } catch (ValidationException) {
            $this->eventos->ejecutar($pedido, 'inventario', 'Pago confirmado sin existencias apartadas (la reserva había vencido y ya no hay disponible): revisar surtido.');
        }
    }
}
