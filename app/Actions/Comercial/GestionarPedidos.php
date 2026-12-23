<?php

namespace App\Actions\Comercial;

use App\Actions\Tienda\PromocionesPedidoTienda;
use App\Actions\Tienda\ReservarExistenciasPedido;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\DireccionPago;
use App\Enums\EstadoEntregaPedido;
use App\Enums\EstadoFabricacionPedido;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPago;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPedido;
use App\Enums\TipoPago;
use App\Enums\TipoProducto;
use App\Models\AplicacionPromocion;
use App\Models\Cliente;
use App\Models\DireccionCliente;
use App\Models\Impuesto;
use App\Models\LineaPedido;
use App\Models\OrdenProduccion;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Models\User;
use App\Models\UsoCupon;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida del pedido (sin la entrega, que vive en `EntregarPedido`). Toda transición se valida con la
 * máquina de estados de su dimensión y queda en `eventos_pedido` y en la auditoría.
 *
 * Los descuentos requieren `comercial.pedidos.autorizar_descuentos`; esta Action lo verifica porque también la
 * usarán el carrito, el punto de venta y las cotizaciones.
 *
 * Pedidos del checkout de la tienda en línea (`esDeCheckout`):
 * - Sus líneas no se editan desde el ERP (precio con promociones evaluadas en el servidor, existencias apartadas y
 *   usos de promoción ligados a cada línea): se cancela y se crea otro. Tampoco se editan las líneas de un pedido
 *   con reservas de existencias o promociones aplicadas.
 * - Solo se confirman con un cobro registrado (el de la pasarela o uno manual). Al confirmarse, en la misma
 *   transacción, sus usos de promociones y cupones pasan a `aplicado` y sus reservas a `confirmada`.
 *
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 * @phpstan-import-type ResultadoImportes from CalcularImportesPedido
 */
class GestionarPedidos
{
    public function __construct(
        private readonly CalcularImportesPedido $calcular,
        private readonly RegistrarEventoPedido $eventos,
        private readonly ActualizarEstadoPagoPedido $estadoPago,
        private readonly ReconocerVenta $reconocer,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
        private readonly PromocionesPedidoTienda $promociones,
        private readonly ReservarExistenciasPedido $reservas,
        private readonly ServicioInventario $inventario,
    ) {}

    /**
     * Pedido creado por el checkout de la tienda en línea (aceptó términos al comprar).
     */
    public static function esDeCheckout(Pedido $pedido): bool
    {
        return $pedido->canal === CanalPedido::TiendaEnLinea && $pedido->terminos_aceptados_en !== null;
    }

    /**
     * Crea un pedido en borrador con importes calculados en el servidor. Con `descuentosDePromocion = true` los
     * descuentos de línea vienen de `MotorPromociones` evaluado en el servidor (checkout de la tienda) y no requieren
     * el permiso de descuentos manuales; el descuento global siempre lo requiere.
     *
     * @param  list<LineaEntrada>  $lineas
     * @param  array{notas?: string|null, notas_internas?: string|null, direccion?: DireccionCliente|null}  $datos
     *
     * @throws ValidationException
     */
    public function crear(Cliente $cliente, CanalPedido $canal, array $lineas, int $descuentoGlobalCentavos, User $usuario, array $datos = [], bool $descuentosDePromocion = false): Pedido
    {
        $importes = $this->calcular->ejecutar($lineas, $descuentoGlobalCentavos);
        $this->asegurarAutorizacionDescuentos($importes, $usuario, incluirLineas: ! $descuentosDePromocion);

        return DB::transaction(function () use ($cliente, $canal, $importes, $usuario, $datos): Pedido {
            $pedido = Pedido::query()->forceCreate([
                'folio' => $this->folios->siguiente('pedido'),
                'cliente_id' => $cliente->id,
                'canal' => $canal,
                'estado' => EstadoPedido::Borrador,
                'estado_pago' => EstadoPagoPedido::Pendiente,
                'estado_fabricacion' => EstadoFabricacionPedido::NoRequiere,
                'estado_entrega' => EstadoEntregaPedido::Pendiente,
                'notas' => $datos['notas'] ?? null,
                'notas_internas' => $datos['notas_internas'] ?? null,
                'direccion_entrega' => isset($datos['direccion']) ? $this->instantaneaDireccion($datos['direccion']) : null,
                'creado_por' => $usuario->id,
                ...$this->totales($importes),
            ]);

            $this->guardarLineas($pedido, $importes);
            $this->eventos->ejecutar($pedido, 'creado', "Pedido {$pedido->folio} creado ({$canal->etiqueta()})", $usuario);

            return $pedido;
        });
    }

    /**
     * Reemplaza líneas y datos de un pedido en borrador.
     *
     * @param  list<LineaEntrada>  $lineas
     * @param  array{notas?: string|null, notas_internas?: string|null, direccion?: DireccionCliente|null}  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(Pedido $pedido, Cliente $cliente, array $lineas, int $descuentoGlobalCentavos, User $usuario, array $datos = []): Pedido
    {
        $importes = $this->calcular->ejecutar($lineas, $descuentoGlobalCentavos);
        $this->asegurarAutorizacionDescuentos($importes, $usuario);

        return DB::transaction(function () use ($pedido, $cliente, $importes, $usuario, $datos): Pedido {
            $pedido = $this->bloquear($pedido);

            if ($pedido->estado !== EstadoPedido::Borrador) {
                throw ValidationException::withMessages(['estado' => 'Solo se editan pedidos en borrador.']);
            }

            if (self::esDeCheckout($pedido)
                || ReservaInventario::query()->where('pedido_id', $pedido->id)->exists()
                || AplicacionPromocion::query()->where('pedido_id', $pedido->id)->exists()
                || UsoCupon::query()->where('pedido_id', $pedido->id)->exists()) {
                throw ValidationException::withMessages(['lineas' => 'Las líneas de un pedido de la tienda en línea (o con existencias apartadas o promociones aplicadas) no se editan desde el ERP: cancélalo y registra uno nuevo.']);
            }

            $pedido->lineas()->delete();
            $pedido->forceFill([
                'cliente_id' => $cliente->id,
                'notas' => $datos['notas'] ?? null,
                'notas_internas' => $datos['notas_internas'] ?? null,
                'direccion_entrega' => isset($datos['direccion']) ? $this->instantaneaDireccion($datos['direccion']) : null,
                ...$this->totales($importes),
            ])->save();

            $this->guardarLineas($pedido, $importes);
            $this->eventos->ejecutar($pedido, 'editado', 'Pedido editado en borrador', $usuario);

            return $pedido;
        });
    }

    /**
     * @throws ValidationException
     */
    public function confirmar(Pedido $pedido, User $usuario): Pedido
    {
        return DB::transaction(function () use ($pedido, $usuario): Pedido {
            $pedido = $this->bloquear($pedido);
            $pedido->estado->asegurarTransicionA(EstadoPedido::Confirmado);

            if ($pedido->lineas()->doesntExist()) {
                throw ValidationException::withMessages(['lineas' => 'El pedido no tiene líneas.']);
            }

            $deCheckout = self::esDeCheckout($pedido);

            if ($deCheckout && ! $this->tieneCobroRegistrado($pedido)) {
                throw ValidationException::withMessages(['estado' => 'Los pedidos de la tienda en línea se confirman al recibir su pago: registra el cobro antes de confirmarlo.']);
            }

            $requiereFabricacion = $pedido->lineas()
                ->whereHas('variante.producto', fn ($q) => $q->whereIn('tipo', [TipoProducto::BajoPedido, TipoProducto::Personalizable]))
                ->exists();

            $pedido->forceFill([
                'estado' => EstadoPedido::Confirmado,
                'confirmado_en' => CarbonImmutable::now(),
                'estado_fabricacion' => $requiereFabricacion ? EstadoFabricacionPedido::Pendiente : EstadoFabricacionPedido::NoRequiere,
            ])->save();

            $this->eventos->ejecutar($pedido, 'estado', 'Pedido confirmado', $usuario, 'general', EstadoPedido::Borrador->value, EstadoPedido::Confirmado->value);
            $this->auditoria->registrar('confirmar', 'comercial', $pedido, ['estado' => 'borrador'], ['estado' => 'confirmado'], "Pedido {$pedido->folio} confirmado", usuario: $usuario);

            if ($deCheckout) {
                $this->promociones->confirmar($pedido);

                try {
                    $this->reservas->ejecutar($pedido, null);
                    $this->inventario->confirmarReservas($pedido);
                } catch (ValidationException) {
                    $this->eventos->ejecutar($pedido, 'inventario', 'Pedido confirmado sin existencias apartadas (la reserva había vencido y ya no hay disponible): revisar surtido.');
                }
            }

            return $pedido;
        });
    }

    /**
     * Cancela un pedido sin entregas. Los cobros quedan como saldo a favor (o se reembolsan con
     * `RegistrarReembolso`); nunca se convierten en ingreso. Un cargo por cancelación autorizado se reconoce como
     * venta explícita de concepto `cargo_cancelacion` y se cubre con los anticipos (§4). Libera los usos de promociones
     * y cupones del pedido (tienda en línea).
     *
     * @param  array{total_centavos: int, impuesto?: Impuesto|null}|null  $cargoCancelacion  Importe con impuesto incluido.
     *
     * @throws ValidationException
     */
    public function cancelar(Pedido $pedido, string $motivo, User $usuario, ?array $cargoCancelacion = null, ?string $claveIdempotencia = null): Pedido
    {
        return DB::transaction(function () use ($pedido, $motivo, $usuario, $cargoCancelacion, $claveIdempotencia): Pedido {
            $pedido = $this->bloquear($pedido);
            $anterior = $pedido->estado;
            $anterior->asegurarTransicionA(EstadoPedido::Cancelado);

            if ($pedido->estado_entrega !== EstadoEntregaPedido::Pendiente) {
                throw ValidationException::withMessages(['estado' => 'El pedido ya tiene entregas: registra una nota de crédito en lugar de cancelarlo.']);
            }

            $ordenesActivas = OrdenProduccion::query()
                ->where('pedido_id', $pedido->id)
                ->whereIn('estado', array_map(fn (EstadoOrdenProduccion $e): string => $e->value, EstadoOrdenProduccion::activos()))
                ->pluck('folio');

            if ($ordenesActivas->isNotEmpty()) {
                throw ValidationException::withMessages(['estado' => 'El pedido tiene órdenes de producción activas ('.$ordenesActivas->implode(', ').'): cancélalas junto con el pedido.']);
            }

            if ($cargoCancelacion !== null && $cargoCancelacion['total_centavos'] > 0) {
                $impuesto = $cargoCancelacion['impuesto'] ?? null;
                $importes = $this->calcular->ejecutar([[
                    'concepto' => ConceptoLinea::CargoCancelacion,
                    'descripcion' => "Cargo por cancelación del pedido {$pedido->folio}",
                    'cantidad' => '1',
                    'precio_lista_centavos' => $cargoCancelacion['total_centavos'],
                    'precio_incluye_impuestos' => true,
                    'impuesto' => $impuesto,
                ]]);

                $this->reconocer->ejecutar(
                    lineas: array_map(fn (array $linea): array => [...$linea, 'linea_pedido_id' => null], $importes['lineas']),
                    canal: $pedido->canal,
                    fecha: CarbonImmutable::now(),
                    claveIdempotencia: 'pedido:'.$pedido->id.':cargo_cancelacion:'.($claveIdempotencia ?? 'unico'),
                    usuario: $usuario,
                    pedido: $pedido,
                    cliente: $pedido->cliente,
                );
            }

            $fabricacion = $pedido->estado_fabricacion->puedeTransicionarA(EstadoFabricacionPedido::Cancelada)
                ? EstadoFabricacionPedido::Cancelada
                : $pedido->estado_fabricacion;

            $pedido->forceFill([
                'estado' => EstadoPedido::Cancelado,
                'estado_entrega' => EstadoEntregaPedido::Cancelada,
                'estado_fabricacion' => $fabricacion,
                'cancelado_en' => CarbonImmutable::now(),
                'cancelado_por' => $usuario->id,
                'motivo_cancelacion' => $motivo,
            ])->save();

            $this->eventos->ejecutar($pedido, 'estado', "Pedido cancelado: {$motivo}", $usuario, 'general', $anterior->value, EstadoPedido::Cancelado->value);
            $this->promociones->revertir($pedido, 'pedido cancelado');
            $this->auditoria->registrar('cancelar', 'comercial', $pedido, ['estado' => $anterior->value], ['estado' => 'cancelado', 'cargo_cancelacion_centavos' => $cargoCancelacion['total_centavos'] ?? 0], "Pedido {$pedido->folio} cancelado", $motivo, usuario: $usuario);
            $this->estadoPago->ejecutar($pedido, $usuario);

            return $pedido;
        });
    }

    private function tieneCobroRegistrado(Pedido $pedido): bool
    {
        return Pago::query()
            ->where('pedido_id', $pedido->id)
            ->where('tipo', TipoPago::CobroCliente)
            ->where('direccion', DireccionPago::Entrada)
            ->where('estado', EstadoPago::Registrado)
            ->exists();
    }

    /**
     * @throws ValidationException
     */
    public function cambiarFabricacion(Pedido $pedido, EstadoFabricacionPedido $nuevo, User $usuario): Pedido
    {
        return DB::transaction(function () use ($pedido, $nuevo, $usuario): Pedido {
            $pedido = $this->bloquear($pedido);

            if ($pedido->estado !== EstadoPedido::Confirmado) {
                throw ValidationException::withMessages(['estado_fabricacion' => 'Solo los pedidos confirmados cambian su estado de fabricación.']);
            }

            $anterior = $pedido->estado_fabricacion;
            $anterior->asegurarTransicionA($nuevo, 'estado_fabricacion');
            $pedido->forceFill(['estado_fabricacion' => $nuevo])->save();
            $this->eventos->ejecutar($pedido, 'estado', "Fabricación: {$nuevo->etiqueta()}", $usuario, 'fabricacion', $anterior->value, $nuevo->value);

            return $pedido;
        });
    }

    /**
     * Ajusta el descuento de una línea aún no entregada (p. ej. un acuerdo con el cliente antes de entregar).
     * Recalcula la línea y los totales; el excedente cobrado puede reembolsarse antes del reconocimiento (E10-B).
     *
     * @throws ValidationException
     */
    public function ajustarDescuentoLinea(LineaPedido $linea, int $descuentoCentavos, User $usuario): Pedido
    {
        if (! $usuario->can('comercial.pedidos.autorizar_descuentos')) {
            throw ValidationException::withMessages(['descuento' => 'No tienes autorización para otorgar descuentos.']);
        }

        return DB::transaction(function () use ($linea, $descuentoCentavos, $usuario): Pedido {
            $pedido = $this->bloquear($linea->pedido);

            if (! in_array($pedido->estado, [EstadoPedido::Borrador, EstadoPedido::Confirmado], true)) {
                throw ValidationException::withMessages(['estado' => 'El pedido no admite cambios de descuento.']);
            }

            /** @var LineaPedido $linea */
            $linea = $pedido->lineas()->whereKey($linea->id)->lockForUpdate()->firstOrFail();

            if (Decimal::esPositivo(Decimal::normalizar($linea->cantidad_entregada))) {
                throw ValidationException::withMessages(['descuento' => 'La línea ya tiene entregas; usa una nota de crédito.']);
            }

            $importeLista = Decimal::importeCentavos(Decimal::normalizar($linea->cantidad), (string) $linea->precio_lista_centavos);
            $neto = $importeLista - $descuentoCentavos - $linea->descuento_prorrateado_centavos;

            if ($descuentoCentavos < 0 || $neto < 0) {
                throw ValidationException::withMessages(['descuento' => 'El descuento no puede exceder el importe de la línea.']);
            }

            $tasa = Decimal::normalizar($linea->tasa_impuesto, Decimal::ESCALA_COSTO);

            if ($linea->precio_incluye_impuestos) {
                $subtotal = CalcularImportesPedido::baseDesdeTotal($neto, $tasa);
                $total = $neto;
            } else {
                $subtotal = $neto;
                $total = $subtotal + CalcularImportesPedido::impuestoSobreBase($subtotal, $tasa);
            }

            $anterior = $linea->descuento_linea_centavos;
            $linea->forceFill([
                'descuento_linea_centavos' => $descuentoCentavos,
                'descuento_centavos' => $linea->importe_bruto_centavos - $subtotal,
                'subtotal_centavos' => $subtotal,
                'impuesto_centavos' => $total - $subtotal,
                'total_centavos' => $total,
            ])->save();

            $lineas = $pedido->lineas()->get();
            $pedido->forceFill([
                'descuento_centavos' => (int) $lineas->sum('descuento_centavos'),
                'subtotal_centavos' => (int) $lineas->sum('subtotal_centavos'),
                'impuesto_centavos' => (int) $lineas->sum('impuesto_centavos'),
                'total_centavos' => (int) $lineas->sum('total_centavos'),
            ])->save();

            $this->eventos->ejecutar($pedido, 'descuento', "Descuento de «{$linea->descripcion}» ajustado", $usuario, datos: ['linea_pedido_id' => $linea->id, 'anterior_centavos' => $anterior, 'nuevo_centavos' => $descuentoCentavos]);
            $this->auditoria->registrar('autorizar_descuento', 'comercial', $pedido, ['descuento_linea_centavos' => $anterior], ['descuento_linea_centavos' => $descuentoCentavos, 'linea_pedido_id' => $linea->id], "Descuento en {$pedido->folio}", usuario: $usuario);
            $this->estadoPago->ejecutar($pedido, $usuario);

            return $pedido;
        });
    }

    private function bloquear(Pedido $pedido): Pedido
    {
        return Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  ResultadoImportes  $importes
     *
     * @throws ValidationException
     */
    private function asegurarAutorizacionDescuentos(array $importes, User $usuario, bool $incluirLineas = true): void
    {
        $conDescuento = $importes['descuento_global_centavos'] > 0
            || ($incluirLineas && array_sum(array_column($importes['lineas'], 'descuento_linea_centavos')) > 0);

        if ($conDescuento && ! $usuario->can('comercial.pedidos.autorizar_descuentos')) {
            throw ValidationException::withMessages(['descuento_global' => 'No tienes autorización para otorgar descuentos.']);
        }
    }

    /**
     * @param  ResultadoImportes  $importes
     * @return array<string, int>
     */
    private function totales(array $importes): array
    {
        return [
            'importe_bruto_centavos' => $importes['importe_bruto_centavos'],
            'descuento_global_centavos' => $importes['descuento_global_centavos'],
            'descuento_centavos' => $importes['descuento_centavos'],
            'subtotal_centavos' => $importes['subtotal_centavos'],
            'impuesto_centavos' => $importes['impuesto_centavos'],
            'total_centavos' => $importes['total_centavos'],
        ];
    }

    /**
     * @param  ResultadoImportes  $importes
     */
    private function guardarLineas(Pedido $pedido, array $importes): void
    {
        foreach ($importes['lineas'] as $linea) {
            LineaPedido::query()->forceCreate([...$linea, 'pedido_id' => $pedido->id]);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function instantaneaDireccion(DireccionCliente $direccion): array
    {
        return $direccion->only(['destinatario', 'telefono', 'calle', 'numero_exterior', 'numero_interior', 'colonia', 'municipio', 'estado', 'codigo_postal', 'pais', 'referencias']);
    }
}
