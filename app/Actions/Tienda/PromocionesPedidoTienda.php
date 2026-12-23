<?php

namespace App\Actions\Tienda;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Enums\CanalPedido;
use App\Enums\EstadoUsoPromocion;
use App\Models\AplicacionPromocion;
use App\Models\Cliente;
use App\Models\Cupon;
use App\Models\LineaPedido;
use App\Models\Pedido;
use App\Models\Promocion;
use App\Models\UsoCupon;
use App\Models\VarianteProducto;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Comercial\CargadorPromociones;
use App\Services\Comercial\ContextoPromocion;
use App\Services\Comercial\LineaPromocion;
use App\Services\Comercial\MotorPromociones;
use App\Services\Comercial\ResultadoPromocion;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Promociones y cupones de la tienda en línea (canal `tienda_en_linea`), siempre evaluados en el servidor con
 * `MotorPromociones`. El descuento se refleja en las líneas del pedido como descuento de línea (lo calcula
 * `CalcularImportesPedido`); el envío nunca se descuenta.
 *
 * Ciclo de un uso en línea (ligado a `pedido_id` / `linea_pedido_id`):
 * 1. **Checkout** (`reservar`, en la transacción que crea el pedido, con promociones y cupones bloqueados por
 *    `CargadorPromociones`): nace `reservado`; ya cuenta para los límites, así que dos pedidos simultáneos con un
 *    cupón de un solo uso no obtienen ambos el descuento y nunca se cobra un descuento que luego no se respeta.
 * 2. **Inicio del pago** (`revalidar`, con el pedido bloqueado): la promoción y el cupón siguen activos y vigentes;
 *    si la reserva del uso había vencido, se vuelve a apartar con límites bloqueados o se rechaza el pago.
 * 3. **Pago confirmado** (`confirmar`, en la transacción que confirma el pedido): pasa a `aplicado`. Idempotente.
 * 4. **Cancelación o vencimiento sin pago** (`revertir`): pasa a `revertido` y libera el límite.
 *
 * Si al pagar una promoción ya no está vigente, el cliente puede volver al carrito (`ReabrirCarritoDePedido`): el
 * pedido se cancela, se liberan reservas y usos, y el carrito se recalcula sin esa promoción.
 */
class PromocionesPedidoTienda
{
    public const string SUGERENCIA_CARRITO = 'Puedes volver a tu carrito para recalcular el precio sin la promoción: este pedido se cancela y sus productos regresan al carrito.';

    public function __construct(
        private readonly CargadorPromociones $cargador,
        private readonly MotorPromociones $motor,
        private readonly RegistrarEventoPedido $eventos,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * Evalúa las promociones sobre las líneas de producto del carrito. `$calculadas` son las mismas líneas sin
     * promoción (mismo orden); el importe que ve el motor es cantidad × precio de lista (con personalización).
     *
     * @param  list<VarianteProducto>  $variantes
     * @param  list<array{cantidad: string, precio_lista_centavos: int}>  $calculadas
     * @return array{resultado: ResultadoPromocion, codigos_invalidos: list<string>}
     */
    public function evaluar(array $variantes, array $calculadas, ?string $codigoCupon, ?Cliente $cliente, bool $bloquear = false): array
    {
        $lineas = [];

        foreach ($variantes as $indice => $variante) {
            $producto = $variante->producto;
            $lineas[] = new LineaPromocion(
                indice: $indice,
                importeCentavos: Decimal::importeCentavos($calculadas[$indice]['cantidad'], (string) $calculadas[$indice]['precio_lista_centavos']),
                productoId: $producto->id,
                categoriaId: $producto->categoria_producto_id,
                coleccionIds: array_values($producto->colecciones()->pluck('colecciones.id')->map(fn (mixed $id): int => (int) $id)->all()),
            );
        }

        $codigos = $codigoCupon !== null && $codigoCupon !== '' ? [$codigoCupon] : [];
        $carga = $this->cargador->cargar(CanalPedido::TiendaEnLinea, $codigos, $cliente, $bloquear);
        $resultado = $this->motor->evaluar(new ContextoPromocion(CanalPedido::TiendaEnLinea, CarbonImmutable::now(), $lineas, $carga['promociones'], $cliente?->id));

        return ['resultado' => $resultado, 'codigos_invalidos' => $carga['codigos_invalidos']];
    }

    /**
     * Motivo legible por el que el cupón capturado no se aplica (null = se aplica o no hay cupón).
     *
     * @param  array{resultado: ResultadoPromocion, codigos_invalidos: list<string>}  $evaluacion
     */
    public static function motivoCupon(array $evaluacion, ?string $codigoCupon): ?string
    {
        if ($codigoCupon === null || $codigoCupon === '') {
            return null;
        }

        if ($evaluacion['codigos_invalidos'] !== []) {
            return 'Este cupón no existe o ya no está disponible.';
        }

        foreach ($evaluacion['resultado']->rechazadas as $rechazada) {
            if ($rechazada->codigoCupon !== null) {
                return $rechazada->motivo;
            }
        }

        return null;
    }

    /**
     * Registra el origen de los descuentos y el uso del cupón como `reservado` (transacción del checkout). Las
     * líneas del pedido se ligan por su `orden`, que es el índice de la línea evaluada.
     */
    public function reservar(Pedido $pedido, ResultadoPromocion $resultado, ?Cliente $cliente): void
    {
        if ($resultado->aplicadas === []) {
            return;
        }

        /** @var Collection<int, LineaPedido> $lineas */
        $lineas = $pedido->lineas()->get()->keyBy('orden');

        foreach ($resultado->aplicadas as $aplicada) {
            foreach ($aplicada->porLinea as $indice => $monto) {
                $linea = $lineas->get($indice);

                if ($linea === null) {
                    throw ValidationException::withMessages(['lineas' => 'No se pudo ligar la promoción a la línea del pedido.']);
                }

                AplicacionPromocion::query()->forceCreate([
                    'promocion_id' => $aplicada->promocionId,
                    'cupon_id' => $aplicada->cuponId,
                    'pedido_id' => $pedido->id,
                    'linea_pedido_id' => $linea->id,
                    'cliente_id' => $cliente?->id,
                    'descuento_centavos' => $monto,
                    'estado' => EstadoUsoPromocion::Reservado,
                ]);
            }

            if ($aplicada->cuponId !== null) {
                UsoCupon::query()->forceCreate([
                    'cupon_id' => $aplicada->cuponId,
                    'promocion_id' => $aplicada->promocionId,
                    'pedido_id' => $pedido->id,
                    'cliente_id' => $cliente?->id,
                    'descuento_centavos' => $aplicada->descuentoCentavos,
                    'estado' => EstadoUsoPromocion::Reservado,
                    'clave_idempotencia' => "pedido:{$pedido->id}:cupon:{$aplicada->cuponId}",
                ]);
            }

            $cupon = $aplicada->codigoCupon !== null ? " (cupón {$aplicada->codigoCupon})" : '';
            $this->eventos->ejecutar($pedido, 'promocion', "Promoción «{$aplicada->nombre}»{$cupon}: −$".Importe::aPesos($aplicada->descuentoCentavos), datos: [
                'promocion_id' => $aplicada->promocionId, 'cupon_id' => $aplicada->cuponId, 'descuento_centavos' => $aplicada->descuentoCentavos,
            ]);
        }

        $this->auditoria->registrar(
            accion: 'aplicar_promociones',
            modulo: 'tienda',
            entidad: $pedido,
            valoresNuevos: [
                'descuento_promociones_centavos' => $resultado->descuentoTotalCentavos,
                'promociones' => array_map(fn ($a): array => ['promocion_id' => $a->promocionId, 'cupon' => $a->codigoCupon, 'descuento_centavos' => $a->descuentoCentavos], $resultado->aplicadas),
            ],
            descripcion: "Promociones del pedido {$pedido->folio}",
        );
    }

    /**
     * Al iniciar el pago (pedido bloqueado por quien llama): cada promoción del pedido sigue activa y vigente en la
     * tienda y su cupón activo. Si el uso había vencido (`revertido`), se vuelve a apartar con promoción y cupón
     * bloqueados, respetando los límites; si ya no hay usos, el pago se rechaza.
     *
     * @throws ValidationException
     */
    public function revalidar(Pedido $pedido, ?CarbonImmutable $instante = null): void
    {
        $instante ??= CarbonImmutable::now();
        $aplicaciones = AplicacionPromocion::query()->where('pedido_id', $pedido->id)->orderBy('id')->get();

        if ($aplicaciones->isEmpty()) {
            return;
        }

        $cliente = Cliente::query()->find($pedido->cliente_id);

        foreach ($aplicaciones->groupBy('promocion_id') as $promocionId => $deLaPromocion) {
            $cuponId = $deLaPromocion->first()?->cupon_id;
            // Mismo orden de bloqueo que `CargadorPromociones`: cupón → promoción.
            $cupon = $cuponId !== null ? Cupon::query()->whereKey($cuponId)->lockForUpdate()->first() : null;
            /** @var Promocion $promocion */
            $promocion = Promocion::query()->whereKey($promocionId)->lockForUpdate()->firstOrFail();

            if (! self::vigente($promocion, $cuponId, $cupon, $instante)) {
                throw ValidationException::withMessages(['pedido' => "La promoción «{$promocion->nombre}» de este pedido ya no está vigente, por lo que no puede pagarse con ese precio. ".self::SUGERENCIA_CARRITO]);
            }

            $vencidas = $deLaPromocion->filter(fn (AplicacionPromocion $a): bool => $a->estado === EstadoUsoPromocion::Revertido);

            if ($vencidas->isEmpty()) {
                continue;
            }

            if (! $this->conUsosDisponibles($promocion, $cupon, $cliente, bloquear: true)) {
                throw ValidationException::withMessages(['pedido' => "La promoción «{$promocion->nombre}» ya no tiene usos disponibles, por lo que este pedido no puede pagarse con ese precio. ".self::SUGERENCIA_CARRITO]);
            }

            foreach ($vencidas as $aplicacion) {
                $aplicacion->forceFill(['estado' => EstadoUsoPromocion::Reservado])->save();
            }

            UsoCupon::query()->where('pedido_id', $pedido->id)->where('promocion_id', $promocionId)->where('estado', EstadoUsoPromocion::Revertido)->get()
                ->each(fn (UsoCupon $uso) => $uso->forceFill(['estado' => EstadoUsoPromocion::Reservado])->save());
        }
    }

    /**
     * Sin bloqueos (para mostrarlo antes de pagar): nombres de las promociones del pedido que impedirían pagarlo
     * porque ya no están vigentes o, si su uso venció, ya no tienen usos disponibles.
     *
     * @return list<string>
     */
    public function promocionesQueImpidenPagar(Pedido $pedido, ?CarbonImmutable $instante = null): array
    {
        $instante ??= CarbonImmutable::now();
        $aplicaciones = AplicacionPromocion::query()->where('pedido_id', $pedido->id)->orderBy('id')->get();
        $cliente = $aplicaciones->isEmpty() ? null : Cliente::query()->find($pedido->cliente_id);
        $nombres = [];

        foreach ($aplicaciones->groupBy('promocion_id') as $promocionId => $deLaPromocion) {
            $cuponId = $deLaPromocion->first()?->cupon_id;
            $cupon = $cuponId !== null ? Cupon::query()->find($cuponId) : null;
            $promocion = Promocion::query()->find($promocionId);

            if ($promocion === null) {
                continue;
            }

            $vencida = $deLaPromocion->contains(fn (AplicacionPromocion $a): bool => $a->estado === EstadoUsoPromocion::Revertido);

            if (! self::vigente($promocion, $cuponId, $cupon, $instante) || ($vencida && ! $this->conUsosDisponibles($promocion, $cupon, $cliente, bloquear: false))) {
                $nombres[] = $promocion->nombre;
            }
        }

        return $nombres;
    }

    private static function vigente(Promocion $promocion, ?int $cuponId, ?Cupon $cupon, CarbonImmutable $instante): bool
    {
        return $promocion->activa && $promocion->canal_tienda_en_linea
            && $instante->greaterThanOrEqualTo($promocion->inicia_en)
            && ($promocion->termina_en === null || $instante->lessThan($promocion->termina_en))
            && ($cuponId === null || ($cupon !== null && $cupon->activo));
    }

    private function conUsosDisponibles(Promocion $promocion, ?Cupon $cupon, ?Cliente $cliente, bool $bloquear): bool
    {
        $evaluable = $this->cargador->evaluable($promocion, $cupon, $cliente, bloquear: $bloquear);

        return ! (($evaluable->usosRestantes !== null && $evaluable->usosRestantes <= 0)
            || ($evaluable->usosRestantesCliente !== null && $evaluable->usosRestantesCliente <= 0));
    }

    /**
     * Pago confirmado: los usos del pedido pasan a `aplicado` (idempotente). Un uso que había vencido se aplica de
     * todos modos (el cliente ya pagó ese precio) y queda anotado en el pedido. Devuelve cuántas filas cambió.
     */
    public function confirmar(Pedido $pedido): int
    {
        return DB::transaction(function () use ($pedido): int {
            $pendientes = [
                ...AplicacionPromocion::query()->where('pedido_id', $pedido->id)->where('estado', '!=', EstadoUsoPromocion::Aplicado)->lockForUpdate()->get()->all(),
                ...UsoCupon::query()->where('pedido_id', $pedido->id)->where('estado', '!=', EstadoUsoPromocion::Aplicado)->lockForUpdate()->get()->all(),
            ];
            $reactivados = 0;

            foreach ($pendientes as $uso) {
                $reactivados += $uso->estado === EstadoUsoPromocion::Revertido ? 1 : 0;
                $uso->forceFill(['estado' => EstadoUsoPromocion::Aplicado])->save();
            }

            if ($reactivados > 0) {
                $this->eventos->ejecutar($pedido, 'promocion', 'Pago recibido después de vencer la reserva de la promoción: el descuento cobrado se respeta y el uso se registró (puede exceder el límite).');
            }

            return count($pendientes);
        });
    }

    /**
     * Cancelación o vencimiento sin pago: libera los usos del pedido. Devuelve cuántas filas cambió.
     */
    public function revertir(Pedido $pedido, string $motivo): int
    {
        return DB::transaction(function () use ($pedido, $motivo): int {
            $vigentes = [
                ...AplicacionPromocion::query()->where('pedido_id', $pedido->id)->whereIn('estado', EstadoUsoPromocion::cuentanParaLimite())->lockForUpdate()->get()->all(),
                ...UsoCupon::query()->where('pedido_id', $pedido->id)->whereIn('estado', EstadoUsoPromocion::cuentanParaLimite())->lockForUpdate()->get()->all(),
            ];

            foreach ($vigentes as $uso) {
                $uso->forceFill(['estado' => EstadoUsoPromocion::Revertido])->save();
            }

            if ($vigentes !== []) {
                $this->eventos->ejecutar($pedido, 'promocion', "Promociones liberadas: {$motivo}");
            }

            return count($vigentes);
        });
    }

    /**
     * Pedidos en línea con usos de promoción aún reservados (candidatos a liberarse por vencimiento).
     *
     * @return list<int>
     */
    public function pedidosConUsosReservados(): array
    {
        $aplicaciones = AplicacionPromocion::query()->whereNotNull('pedido_id')->where('estado', EstadoUsoPromocion::Reservado)->distinct()->pluck('pedido_id');
        $cupones = UsoCupon::query()->whereNotNull('pedido_id')->where('estado', EstadoUsoPromocion::Reservado)->distinct()->pluck('pedido_id');

        return array_values($aplicaciones->merge($cupones)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all());
    }
}
