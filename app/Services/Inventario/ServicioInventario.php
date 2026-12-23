<?php

namespace App\Services\Inventario;

use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Enums\EstadoConteoFisico;
use App\Enums\EstadoReservaInventario;
use App\Enums\TipoMovimientoInventario;
use App\Events\ExistenciaBajoMinimo;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\ConteoFisico;
use App\Models\Existencia;
use App\Models\LineaConteoFisico;
use App\Models\LineaPedido;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\OrdenProduccion;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Models\Venta;
use App\Services\Finanzas\RangoComercial;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as ConsultaBase;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Único punto que modifica existencias. Cada cambio produce un movimiento inmutable en la misma transacción.
 *
 * Concurrencia: bloquea la fila del artículo (`lockForUpdate`) antes de leer existencias y costo, de modo que
 * dos movimientos simultáneos del mismo artículo se serializan, aunque sean de ubicaciones o lotes distintos.
 * Valoración: costo promedio ponderado global del artículo, expresado en centavos por unidad (DECIMAL 18,6);
 * ubicaciones y lotes no tienen costo propio. Idempotencia: `clave_idempotencia` única.
 *
 * Ubicación y lote: la existencia se lleva por almacén + artículo + ubicación (opcional) + lote (obligatorio si
 * el artículo controla lotes, prohibido si no). `saldo_resultante` es el saldo del artículo en el almacén
 * completo (todas sus ubicaciones y lotes), para que el kárdex por almacén siga siendo continuo.
 *
 * Periodo financiero: cada movimiento se fecha en el mes comercial vigente, que debe estar abierto
 * (`AsegurarPeriodoAbierto`, FINANCIAL_RULES §10); en un periodo cerrado el movimiento se rechaza.
 *
 * Reservas: apartan existencias de un pedido de la tienda o de una orden de producción liberada incrementando
 * `existencias.cantidad_reservada` con el artículo y las filas bloqueadas, en el mismo orden de bloqueo que
 * `registrar()` (artículo → existencia). Una reserva puede repartirse en varias filas del almacén (ubicaciones y
 * lotes) con la misma asignación que las salidas repartidas. Disponible para reservar = Σ max(0, cantidad −
 * cantidad_reservada) de las filas asignables (`consultaDisponibleParaReserva`, única fórmula para catálogo, ficha,
 * carrito y reserva).
 *
 * Salidas y reservas (`TipoMovimientoInventario::respetaReservas`): una salida de venta, transferencia, consumo de
 * producción o devolución a proveedor solo usa lo no reservado, más las reservas de su propio dueño
 * (`consumeReservasDe`), que consume en la misma transacción. Las bajas físicas (ajuste negativo, merma, producto
 * dañado) no se bloquean por reservas.
 *
 * Asignación automática (`registrarSalidaRepartida`, `apartar`): primero las filas con reservas del dueño; después
 * FEFO (lote con caducidad más próxima primero, sin caducidad al final; lotes vencidos excluidos), y dentro del lote
 * la fila sin ubicación antes que las ubicaciones. Cada pieza es un movimiento con clave derivada
 * (`{clave}` la primera, `{clave}:p{n}` las siguientes).
 *
 * Conteos físicos: mientras un conteo está en curso, las filas de su hoja (artículo + ubicación + lote) no admiten
 * movimientos salvo los ajustes del propio cierre; así el ajuste del conteo nunca duplica lo vendido o recibido
 * durante el conteo.
 */
class ServicioInventario
{
    public function __construct(private readonly AsegurarPeriodoAbierto $periodos) {}

    /**
     * Movimiento sobre una sola fila (almacén + ubicación + lote indicados).
     *
     * @param  string  $cantidad  Cantidad positiva; el signo lo determina el tipo.
     * @param  string|null  $costoUnitario  Centavos por unidad. Requerido en entradas que recalculan el costo promedio.
     * @param  Pedido|OrdenProduccion|null  $consumeReservasDe  Dueño cuyas reservas de esta fila consume la salida. Si
     *                                                          se omite, una `salida_venta` cuyo origen es una venta de pedido usa ese pedido.
     * @param  CarbonInterface|null  $fecha  Fecha del hecho (p. ej. la de una recepción): resuelve el periodo financiero, que
     *                                       debe estar abierto, y se guarda como `created_at` del movimiento. Por omisión, ahora.
     */
    public function registrar(
        ArticuloInventario $articulo,
        Almacen $almacen,
        TipoMovimientoInventario $tipo,
        string $cantidad,
        ?string $costoUnitario = null,
        ?Model $origen = null,
        ?string $motivo = null,
        ?string $claveIdempotencia = null,
        ?string $grupo = null,
        ?User $usuario = null,
        ?UbicacionAlmacen $ubicacion = null,
        ?LoteInventario $lote = null,
        Pedido|OrdenProduccion|null $consumeReservasDe = null,
        ?CarbonInterface $fecha = null,
    ): MovimientoInventario {
        $cantidad = Decimal::normalizar($cantidad);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        if ($tipo->recalculaCostoPromedio() && $costoUnitario === null) {
            throw ValidationException::withMessages(['costo_unitario' => 'Esta entrada requiere costo unitario.']);
        }

        $consumeReservasDe ??= $this->duenoImplicito($tipo, $origen);

        try {
            $movimiento = $this->registrarEnTransaccion($articulo, $almacen, $tipo, $cantidad, $costoUnitario, $origen, $motivo, $claveIdempotencia, $grupo, $usuario, $ubicacion, $lote, $consumeReservasDe, $fecha);
        } catch (UniqueConstraintViolationException $excepcion) {
            // Dos solicitudes simultáneas con la misma clave: la segunda revierte y devuelve el movimiento ya registrado.
            $existente = $claveIdempotencia === null
                ? null
                : MovimientoInventario::query()->where('clave_idempotencia', $claveIdempotencia)->first();

            if ($existente === null) {
                throw $excepcion;
            }

            return $existente;
        }

        // Las transferencias no cambian la existencia total: la salida no debe disparar la alerta de mínimo.
        if ($movimiento->wasRecentlyCreated && ! $tipo->esEntrada() && $tipo !== TipoMovimientoInventario::TransferenciaSalida) {
            $this->notificarSiCruzaMinimo($articulo, Decimal::normalizar($movimiento->cantidad));
        }

        return $movimiento;
    }

    private function registrarEnTransaccion(
        ArticuloInventario $articulo,
        Almacen $almacen,
        TipoMovimientoInventario $tipo,
        string $cantidad,
        ?string $costoUnitario,
        ?Model $origen,
        ?string $motivo,
        ?string $claveIdempotencia,
        ?string $grupo,
        ?User $usuario,
        ?UbicacionAlmacen $ubicacion,
        ?LoteInventario $lote,
        Pedido|OrdenProduccion|null $consumeReservasDe,
        ?CarbonInterface $fecha = null,
    ): MovimientoInventario {
        return DB::transaction(function () use ($articulo, $almacen, $tipo, $cantidad, $costoUnitario, $origen, $motivo, $claveIdempotencia, $grupo, $usuario, $ubicacion, $lote, $consumeReservasDe, $fecha): MovimientoInventario {
            /** @var ArticuloInventario $articulo */
            $articulo = ArticuloInventario::query()->whereKey($articulo->getKey())->lockForUpdate()->firstOrFail();

            // La verificación ocurre con el artículo bloqueado: una solicitud concurrente ya confirmada es visible.
            if ($claveIdempotencia !== null) {
                $existente = MovimientoInventario::query()->where('clave_idempotencia', $claveIdempotencia)->first();

                if ($existente !== null) {
                    return $existente;
                }
            }

            if (! $articulo->activo) {
                throw ValidationException::withMessages(['articulo' => 'El artículo está inactivo.']);
            }

            $periodo = $this->periodos->ejecutar($fecha ?? CarbonImmutable::now(), 'fecha');

            $this->validarUbicacionYLote($articulo, $almacen, $tipo, $ubicacion, $lote);

            if (! $origen instanceof LineaConteoFisico) {
                $this->asegurarFueraDeConteo($articulo, $almacen, $ubicacion, $lote);
            }

            $existencia = $this->existenciaBloqueada($articulo, $almacen, $ubicacion, $lote);
            $cantidadConSigno = $tipo->esEntrada() ? $cantidad : Decimal::negar($cantidad);
            $saldoExistencia = Decimal::sumar(Decimal::normalizar($existencia->cantidad), $cantidadConSigno);
            $reservasPropias = ! $tipo->esEntrada() && $consumeReservasDe !== null
                ? $this->reservasVigentesBloqueadas($consumeReservasDe, $articulo, $existencia)
                : new Collection;

            if (! $tipo->esEntrada() && ! $articulo->permite_negativo) {
                if (Decimal::comparar($saldoExistencia, '0') < 0) {
                    throw ValidationException::withMessages([
                        'cantidad' => "Existencias insuficientes en {$this->descripcionExistencia($almacen, $ubicacion, $lote)}: disponible {$existencia->cantidad}.",
                    ]);
                }

                if ($tipo->respetaReservas()) {
                    $this->asegurarNoTomaReservaAjena($existencia, $cantidad, $saldoExistencia, $reservasPropias, $almacen, $ubicacion, $lote);
                }
            }

            $costoPromedioActual = Decimal::normalizar($articulo->costo_promedio, Decimal::ESCALA_COSTO);
            $costoMovimiento = $costoPromedioActual;
            $costoPromedioNuevo = $costoPromedioActual;

            if ($tipo->recalculaCostoPromedio()) {
                $costoMovimiento = Decimal::normalizar((string) $costoUnitario, Decimal::ESCALA_COSTO);
                $costoPromedioNuevo = $this->costoPromedioPonderado($articulo, $cantidad, $costoMovimiento, $costoPromedioActual);
            }

            $existencia->forceFill(['cantidad' => $saldoExistencia])->save();
            $saldoAlmacen = $this->existenciaEnAlmacen($articulo, $almacen);

            if ($costoPromedioNuevo !== $costoPromedioActual) {
                $articulo->forceFill(['costo_promedio' => $costoPromedioNuevo])->save();
            }

            if (! $tipo->esEntrada() && $consumeReservasDe !== null) {
                // Primero las reservas del dueño en esta fila; lo que falte, de sus reservas del artículo en otras filas.
                $restante = $this->consumirReservas($reservasPropias, $cantidad);

                if (Decimal::esPositivo($restante)) {
                    $this->consumirReservas($this->reservasVigentesBloqueadas($consumeReservasDe, $articulo), $restante);
                }
            }

            return MovimientoInventario::query()->forceCreate([
                'articulo_inventario_id' => $articulo->id,
                'almacen_id' => $almacen->id,
                'ubicacion_almacen_id' => $ubicacion?->id,
                'lote_inventario_id' => $lote?->id,
                'tipo' => $tipo,
                'cantidad' => $cantidadConSigno,
                'costo_unitario' => $costoMovimiento,
                'costo_total_centavos' => Decimal::importeCentavos($cantidadConSigno, $costoMovimiento),
                'saldo_resultante' => $saldoAlmacen,
                'costo_promedio_resultante' => $costoPromedioNuevo,
                'origen_type' => $origen?->getMorphClass(),
                'origen_id' => $origen?->getKey(),
                'grupo' => $grupo,
                'clave_idempotencia' => $claveIdempotencia,
                'motivo' => $motivo,
                'usuario_id' => ($usuario ?? Auth::user())?->getKey(),
                'periodo_financiero_id' => $periodo->id,
                ...($fecha !== null ? ['created_at' => CarbonImmutable::instance($fecha)->utc()] : []),
            ]);
        });
    }

    /**
     * Una salida que respeta reservas no puede dejar la fila con menos existencia que lo que queda reservado después de
     * consumir las reservas propias.
     *
     * @param  Collection<int, ReservaInventario>  $reservasPropias
     *
     * @throws ValidationException
     */
    private function asegurarNoTomaReservaAjena(Existencia $existencia, string $cantidad, string $saldoExistencia, Collection $reservasPropias, Almacen $almacen, ?UbicacionAlmacen $ubicacion, ?LoteInventario $lote): void
    {
        $reservada = Decimal::normalizar($existencia->cantidad_reservada);
        $propia = $this->sumaReservas($reservasPropias);
        $consumida = Decimal::comparar($propia, $cantidad) < 0 ? $propia : $cantidad;

        if (Decimal::comparar($saldoExistencia, Decimal::restar($reservada, $consumida)) >= 0) {
            return;
        }

        $ajena = Decimal::restar($reservada, $propia);
        $libre = Decimal::restar(Decimal::normalizar($existencia->cantidad), $ajena);

        throw ValidationException::withMessages([
            'cantidad' => "Existencias insuficientes en {$this->descripcionExistencia($almacen, $ubicacion, $lote)}: disponible "
                .$this->cantidadLegible(Decimal::comparar($libre, '0') < 0 ? '0' : $libre)
                .' (apartado para otros pedidos u órdenes: '.$this->cantidadLegible($ajena).').',
        ]);
    }

    /**
     * Salida repartida automáticamente entre las filas del almacén (ubicaciones y lotes): primero las filas con
     * reservas de `consumeReservasDe`, después FEFO sobre lo no reservado (ver el docblock de la clase). Cada pieza es
     * un movimiento: la primera con `claveIdempotencia`, las siguientes con `{clave}:p{n}`. Idempotente: si ya hay
     * piezas con esa clave, las devuelve sin mover nada. Todo o nada.
     *
     * @param  Pedido|OrdenProduccion|null  $consumeReservasDe  Si se omite, una `salida_venta` de una venta de pedido usa ese pedido.
     * @return list<MovimientoInventario>
     *
     * @throws ValidationException
     */
    public function registrarSalidaRepartida(
        ArticuloInventario $articulo,
        Almacen $almacen,
        TipoMovimientoInventario $tipo,
        string $cantidad,
        string $claveIdempotencia,
        ?Model $origen = null,
        ?string $motivo = null,
        ?User $usuario = null,
        Pedido|OrdenProduccion|null $consumeReservasDe = null,
        ?string $grupo = null,
        ?CarbonInterface $fecha = null,
    ): array {
        $cantidad = Decimal::normalizar($cantidad);

        if ($tipo->esEntrada()) {
            throw ValidationException::withMessages(['tipo' => 'La salida repartida requiere un tipo de salida.']);
        }

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        $consumeReservasDe ??= $this->duenoImplicito($tipo, $origen);

        try {
            $piezas = DB::transaction(function () use ($articulo, $almacen, $tipo, $cantidad, $claveIdempotencia, $origen, $motivo, $usuario, $consumeReservasDe, $grupo, $fecha): array {
                /** @var ArticuloInventario $bloqueado */
                $bloqueado = ArticuloInventario::query()->whereKey($articulo->getKey())->lockForUpdate()->firstOrFail();
                $previas = $this->piezasRegistradas($claveIdempotencia);

                if ($previas !== []) {
                    return $previas;
                }

                if (! $bloqueado->activo) {
                    throw ValidationException::withMessages(['articulo' => 'El artículo está inactivo.']);
                }

                $piezas = [];

                foreach ($this->asignarSalida($bloqueado, $almacen, $tipo, $cantidad, $consumeReservasDe) as $indice => [$fila, $porcion]) {
                    $piezas[] = $this->registrarEnTransaccion(
                        $bloqueado, $almacen, $tipo, $porcion, null, $origen, $motivo,
                        $this->clavePieza($claveIdempotencia, $indice), $grupo, $usuario, $fila->ubicacion, $fila->lote, $consumeReservasDe, $fecha,
                    );
                }

                return $piezas;
            });
        } catch (UniqueConstraintViolationException $excepcion) {
            $piezas = $this->piezasRegistradas($claveIdempotencia);

            if ($piezas === []) {
                throw $excepcion;
            }

            return $piezas;
        }

        if ($piezas !== [] && $piezas[0]->wasRecentlyCreated && $tipo !== TipoMovimientoInventario::TransferenciaSalida) {
            $this->notificarSiCruzaMinimo($articulo, Decimal::negar($cantidad));
        }

        return $piezas;
    }

    /**
     * Entrada que regresa material a las filas de las que salió (reintegro de producción, cancelación sin documento):
     * reparte `cantidad` entre las filas con salida neta positiva de `movimientos` (salidas menos reintegros previos),
     * de la más reciente a la más antigua y hasta lo que salió de cada una; un excedente va a la fila más reciente.
     * Claves como en `registrarSalidaRepartida`. Idempotente por clave.
     *
     * @param  iterable<MovimientoInventario>  $movimientos  Salidas (y reintegros previos) de un mismo artículo.
     * @return list<MovimientoInventario>
     *
     * @throws ValidationException
     */
    public function reintegrarEnOrigen(
        iterable $movimientos,
        TipoMovimientoInventario $tipo,
        string $cantidad,
        string $claveIdempotencia,
        ?string $costoUnitario = null,
        ?Model $origen = null,
        ?string $motivo = null,
        ?User $usuario = null,
        ?CarbonInterface $fecha = null,
    ): array {
        $cantidad = Decimal::normalizar($cantidad);

        if (! $tipo->esEntrada()) {
            throw ValidationException::withMessages(['tipo' => 'El reintegro requiere un tipo de entrada.']);
        }

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        $previas = $this->piezasRegistradas($claveIdempotencia);

        if ($previas !== []) {
            return $previas;
        }

        $reparto = $this->repartoDeReintegro($movimientos, $cantidad);

        return DB::transaction(function () use ($reparto, $tipo, $claveIdempotencia, $costoUnitario, $origen, $motivo, $usuario, $fecha): array {
            $piezas = [];

            foreach ($reparto as $indice => [$grupo, $porcion]) {
                $piezas[] = $this->registrar(
                    ArticuloInventario::query()->findOrFail($grupo['articulo']),
                    Almacen::query()->findOrFail($grupo['almacen']),
                    $tipo, $porcion, $costoUnitario, $origen, $motivo, $this->clavePieza($claveIdempotencia, $indice),
                    usuario: $usuario,
                    ubicacion: $grupo['ubicacion'] === null ? null : UbicacionAlmacen::query()->findOrFail($grupo['ubicacion']),
                    lote: $grupo['lote'] === null ? null : LoteInventario::query()->findOrFail($grupo['lote']),
                    fecha: $fecha,
                );
            }

            return $piezas;
        });
    }

    /**
     * @param  iterable<MovimientoInventario>  $movimientos
     * @return list<array{0: array{articulo: int, almacen: int, ubicacion: int|null, lote: int|null, neto: string, ultimo: int}, 1: string}>
     *
     * @throws ValidationException
     */
    private function repartoDeReintegro(iterable $movimientos, string $cantidad): array
    {
        /** @var array<string, array{articulo: int, almacen: int, ubicacion: int|null, lote: int|null, neto: string, ultimo: int}> $grupos */
        $grupos = [];

        foreach ($movimientos as $movimiento) {
            $llave = "{$movimiento->articulo_inventario_id}:{$movimiento->almacen_id}:".($movimiento->ubicacion_almacen_id ?? 0).':'.($movimiento->lote_inventario_id ?? 0);
            $grupos[$llave] ??= [
                'articulo' => $movimiento->articulo_inventario_id,
                'almacen' => $movimiento->almacen_id,
                'ubicacion' => $movimiento->ubicacion_almacen_id,
                'lote' => $movimiento->lote_inventario_id,
                'neto' => Decimal::normalizar('0'),
                'ultimo' => 0,
            ];
            $grupos[$llave]['neto'] = Decimal::restar($grupos[$llave]['neto'], Decimal::normalizar($movimiento->cantidad));
            $grupos[$llave]['ultimo'] = max($grupos[$llave]['ultimo'], $movimiento->id);
        }

        $grupos = array_values(array_filter($grupos, fn (array $grupo): bool => Decimal::esPositivo($grupo['neto'])));
        usort($grupos, fn (array $a, array $b): int => $b['ultimo'] <=> $a['ultimo']);

        if ($grupos === [] || count(array_unique(array_column($grupos, 'articulo'))) > 1) {
            throw ValidationException::withMessages(['cantidad' => 'No hay salidas de un solo artículo que reintegrar.']);
        }

        $totalNeto = Decimal::normalizar('0');

        foreach ($grupos as $grupo) {
            $totalNeto = Decimal::sumar($totalNeto, $grupo['neto']);
        }

        $excedente = Decimal::comparar($cantidad, $totalNeto) > 0 ? Decimal::restar($cantidad, $totalNeto) : '0';
        $restante = Decimal::restar($cantidad, $excedente);
        $reparto = [];

        foreach ($grupos as $indice => $grupo) {
            if (! Decimal::esPositivo($restante)) {
                break;
            }

            $porcion = Decimal::comparar($grupo['neto'], $restante) < 0 ? $grupo['neto'] : $restante;
            $restante = Decimal::restar($restante, $porcion);
            $reparto[] = [$grupo, $indice === 0 ? Decimal::sumar($porcion, $excedente) : $porcion];
        }

        return $reparto;
    }

    /**
     * Transfiere entre almacenes (o entre ubicaciones del mismo almacén) con dos movimientos enlazados por `grupo`
     * en una sola transacción. El lote se conserva: sale y entra el mismo lote.
     *
     * @return array{salida: MovimientoInventario, entrada: MovimientoInventario}
     */
    public function transferir(
        ArticuloInventario $articulo,
        Almacen $origen,
        Almacen $destino,
        string $cantidad,
        ?string $motivo = null,
        ?User $usuario = null,
        ?UbicacionAlmacen $ubicacionOrigen = null,
        ?UbicacionAlmacen $ubicacionDestino = null,
        ?LoteInventario $lote = null,
    ): array {
        $this->validarOrigenDistintoDeDestino($origen, $destino, $ubicacionOrigen, $ubicacionDestino);

        $grupo = (string) Str::uuid();

        return DB::transaction(fn (): array => [
            'salida' => $this->registrar($articulo, $origen, TipoMovimientoInventario::TransferenciaSalida, $cantidad, motivo: $motivo, grupo: $grupo, usuario: $usuario, ubicacion: $ubicacionOrigen, lote: $lote),
            'entrada' => $this->registrar($articulo, $destino, TipoMovimientoInventario::TransferenciaEntrada, $cantidad, motivo: $motivo, grupo: $grupo, usuario: $usuario, ubicacion: $ubicacionDestino, lote: $lote),
        ]);
    }

    /**
     * Una transferencia necesita otro almacén u otra ubicación dentro del mismo almacén.
     */
    public function validarOrigenDistintoDeDestino(Almacen $origen, Almacen $destino, ?UbicacionAlmacen $ubicacionOrigen = null, ?UbicacionAlmacen $ubicacionDestino = null): void
    {
        if ($origen->is($destino) && $ubicacionOrigen?->getKey() === $ubicacionDestino?->getKey()) {
            throw ValidationException::withMessages(['almacen_destino_id' => 'El destino debe ser otro almacén u otra ubicación del mismo almacén.']);
        }
    }

    /**
     * Aparta existencias para un pedido en el almacén indicado (predeterminado si se omite), repartidas entre sus
     * filas (ubicaciones y lotes) con la asignación FEFO. Rechaza la reserva si el disponible no alcanza. Devuelve la
     * primera reserva creada (hay una por fila usada).
     *
     * @throws ValidationException
     */
    public function reservar(
        Pedido $pedido,
        ArticuloInventario $articulo,
        string $cantidad,
        ?CarbonInterface $venceEn,
        ?LineaPedido $linea = null,
        ?Almacen $almacen = null,
    ): ReservaInventario {
        return $this->apartar($pedido, $articulo, $cantidad, $almacen ?? $this->almacenDeReservas(), EstadoReservaInventario::Activa, $venceEn, $linea)[0];
    }

    /**
     * Aparta el material de una orden de producción liberada en su almacén (sin vencimiento: estado `confirmada`). Lo
     * consume `registrarSalidaRepartida(..., consumeReservasDe: $orden)` al iniciar y lo libera
     * `liberarReservasDeOrden` al cancelar.
     *
     * @return list<ReservaInventario>
     *
     * @throws ValidationException
     */
    public function reservarParaOrden(OrdenProduccion $orden, ArticuloInventario $articulo, string $cantidad): array
    {
        /** @var Almacen $almacen */
        $almacen = Almacen::query()->findOrFail($orden->almacen_id);

        return $this->apartar($orden, $articulo, $cantidad, $almacen, EstadoReservaInventario::Confirmada, null, null);
    }

    /**
     * @return list<ReservaInventario>
     *
     * @throws ValidationException
     */
    private function apartar(
        Pedido|OrdenProduccion $dueno,
        ArticuloInventario $articulo,
        string $cantidad,
        Almacen $almacen,
        EstadoReservaInventario $estado,
        ?CarbonInterface $venceEn,
        ?LineaPedido $linea,
    ): array {
        $cantidad = Decimal::normalizar($cantidad);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad a reservar debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($dueno, $articulo, $cantidad, $almacen, $estado, $venceEn, $linea): array {
            /** @var ArticuloInventario $articulo */
            $articulo = ArticuloInventario::query()->whereKey($articulo->getKey())->lockForUpdate()->firstOrFail();

            if (! $articulo->activo) {
                throw ValidationException::withMessages(['articulo' => 'El artículo está inactivo.']);
            }

            $restante = $cantidad;
            $disponible = Decimal::normalizar('0');
            $reparto = [];

            foreach ($this->filasAsignables($articulo, $almacen) as $fila) {
                $libre = Decimal::restar(Decimal::normalizar($fila->cantidad), Decimal::normalizar($fila->cantidad_reservada));

                if (! Decimal::esPositivo($libre)) {
                    continue;
                }

                $disponible = Decimal::sumar($disponible, $libre);

                if (Decimal::esPositivo($restante)) {
                    $porcion = Decimal::comparar($libre, $restante) < 0 ? $libre : $restante;
                    $reparto[] = [$fila, $porcion];
                    $restante = Decimal::restar($restante, $porcion);
                }
            }

            if (Decimal::esPositivo($restante)) {
                throw ValidationException::withMessages([
                    'existencias' => 'No hay existencias suficientes: disponible '.$this->cantidadLegible($disponible).'.',
                ]);
            }

            $reservas = [];

            foreach ($reparto as [$fila, $porcion]) {
                $fila->forceFill(['cantidad_reservada' => Decimal::sumar(Decimal::normalizar($fila->cantidad_reservada), $porcion)])->save();

                $reservas[] = ReservaInventario::query()->forceCreate([
                    'existencia_id' => $fila->id,
                    'articulo_inventario_id' => $articulo->id,
                    'almacen_id' => $almacen->id,
                    'pedido_id' => $dueno instanceof Pedido ? $dueno->id : null,
                    'orden_produccion_id' => $dueno instanceof OrdenProduccion ? $dueno->id : null,
                    'linea_pedido_id' => $linea?->id,
                    'cantidad' => $porcion,
                    'estado' => $estado,
                    'vence_en' => $venceEn,
                ]);
            }

            return $reservas;
        });
    }

    /**
     * Disponible vendible en línea / para reservar (sin bloquear): la misma fórmula que `consultaDisponibleParaReserva`
     * para el almacén indicado o, si se omite, el predeterminado activo.
     */
    public function disponibleParaReserva(ArticuloInventario $articulo, ?Almacen $almacen = null): string
    {
        return $this->disponiblesParaReserva([(int) $articulo->getKey()], $almacen)[(int) $articulo->getKey()];
    }

    /**
     * Disponible para reservar de varios artículos en una consulta.
     *
     * @param  list<int>  $articulos
     * @return array<int, string>
     */
    public function disponiblesParaReserva(array $articulos, ?Almacen $almacen = null): array
    {
        $resultado = array_fill_keys($articulos, Decimal::normalizar('0'));

        if ($articulos === []) {
            return $resultado;
        }

        $valores = $this->consultaDisponibleParaReserva($almacen)
            ->whereIn('e.articulo_inventario_id', array_values(array_unique($articulos)))
            ->pluck('disponible', 'articulo_inventario_id');

        foreach ($valores as $articulo => $valor) {
            $resultado[(int) $articulo] = Decimal::normalizar(is_numeric($valor) ? (string) $valor : '0');
        }

        return $resultado;
    }

    /**
     * Única fórmula de disponibilidad vendible en línea, como consulta agrupada por artículo (columnas
     * `articulo_inventario_id`, `disponible`): almacén indicado o el predeterminado activo, artículos activos, todas las
     * ubicaciones y lotes no vencidos compatibles con el control de lotes del artículo, Σ max(0, cantidad −
     * cantidad_reservada). La usan catálogo, ficha, carrito y la
     * reserva (`apartar` reparte sobre las mismas filas).
     */
    public function consultaDisponibleParaReserva(?Almacen $almacen = null): ConsultaBase
    {
        $libre = 'CASE WHEN e.cantidad - e.cantidad_reservada > 0 THEN e.cantidad - e.cantidad_reservada ELSE 0 END';

        return DB::table('existencias as e')
            ->join('articulos_inventario as ai', 'ai.id', '=', 'e.articulo_inventario_id')
            ->join('almacenes as a', 'a.id', '=', 'e.almacen_id')
            ->leftJoin('lotes_inventario as l', 'l.id', '=', 'e.lote_inventario_id')
            ->where('ai.activo', true)
            ->where('a.activo', true)
            ->when(
                $almacen,
                fn (ConsultaBase $consulta, Almacen $almacen) => $consulta->where('e.almacen_id', $almacen->getKey()),
                fn (ConsultaBase $consulta) => $consulta->where('a.es_predeterminado', true),
            )
            ->where(fn (ConsultaBase $consulta) => $consulta->whereNull('l.fecha_caducidad')->orWhere('l.fecha_caducidad', '>=', $this->hoy()))
            ->where(fn (ConsultaBase $consulta) => $consulta
                ->where(fn (ConsultaBase $conLote) => $conLote->where('ai.controla_lotes', true)->whereNotNull('e.lote_inventario_id'))
                ->orWhere(fn (ConsultaBase $sinLote) => $sinLote->where('ai.controla_lotes', false)->whereNull('e.lote_inventario_id')))
            ->groupBy('e.articulo_inventario_id')
            ->selectRaw("e.articulo_inventario_id as articulo_inventario_id, SUM({$libre}) as disponible");
    }

    /**
     * Pago confirmado: las reservas activas del pedido dejan de vencer.
     */
    public function confirmarReservas(Pedido $pedido): int
    {
        return ReservaInventario::query()
            ->where('pedido_id', $pedido->id)
            ->where('estado', EstadoReservaInventario::Activa)
            ->update(['estado' => EstadoReservaInventario::Confirmada->value, 'vence_en' => null, 'updated_at' => now()]);
    }

    /**
     * Amplía el vencimiento de las reservas activas del pedido (nuevo intento de pago).
     */
    public function extenderReservas(Pedido $pedido, CarbonInterface $venceEn): int
    {
        return ReservaInventario::query()
            ->where('pedido_id', $pedido->id)
            ->where('estado', EstadoReservaInventario::Activa)
            ->update(['vence_en' => $venceEn, 'updated_at' => now()]);
    }

    /**
     * Libera las reservas vigentes del pedido (cancelación o vencimiento) y devuelve cuántas liberó.
     */
    public function liberarReservas(Pedido $pedido, EstadoReservaInventario $destino = EstadoReservaInventario::Liberada, ?string $motivo = null, bool $soloActivas = false): int
    {
        return $this->liberarReservasDe($pedido, $destino, $motivo, $soloActivas);
    }

    /**
     * Libera el material apartado por una orden de producción (cancelación, o el sobrante al iniciar).
     */
    public function liberarReservasDeOrden(OrdenProduccion $orden, ?string $motivo = null): int
    {
        return $this->liberarReservasDe($orden, EstadoReservaInventario::Liberada, $motivo, false);
    }

    private function liberarReservasDe(Pedido|OrdenProduccion $dueno, EstadoReservaInventario $destino, ?string $motivo, bool $soloActivas): int
    {
        if ($destino->aparta()) {
            throw ValidationException::withMessages(['estado' => 'El estado destino debe liberar la reserva.']);
        }

        $columna = $this->columnaDueno($dueno);

        return DB::transaction(function () use ($dueno, $columna, $destino, $motivo, $soloActivas): int {
            $estados = $soloActivas ? [EstadoReservaInventario::Activa->value] : EstadoReservaInventario::vigentes();
            $articulos = ReservaInventario::query()->where($columna, $dueno->getKey())->whereIn('estado', $estados)->distinct()->orderBy('articulo_inventario_id')->pluck('articulo_inventario_id');
            $liberadas = 0;

            foreach ($articulos as $articuloId) {
                ArticuloInventario::query()->whereKey($articuloId)->lockForUpdate()->first();

                $reservas = ReservaInventario::query()
                    ->where($columna, $dueno->getKey())
                    ->where('articulo_inventario_id', $articuloId)
                    ->whereIn('estado', $estados)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($reservas as $reserva) {
                    $this->devolverApartado($reserva, Decimal::normalizar($reserva->cantidad));
                    $reserva->forceFill(['estado' => $destino, 'vence_en' => null, 'finalizada_en' => now(), 'motivo' => $motivo !== null ? mb_substr($motivo, 0, 250) : null])->save();
                    $liberadas++;
                }
            }

            return $liberadas;
        });
    }

    /**
     * Pedidos con reservas activas ya vencidas (las libera quien llama, después de conciliar con la pasarela).
     *
     * @return list<int>
     */
    public function pedidosConReservasVencidas(?CarbonInterface $ahora = null): array
    {
        return array_values(ReservaInventario::query()
            ->whereNotNull('pedido_id')
            ->where('estado', EstadoReservaInventario::Activa)
            ->where('vence_en', '<', $ahora ?? CarbonImmutable::now())
            ->distinct()
            ->orderBy('pedido_id')
            ->pluck('pedido_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Reservas vigentes del dueño para el artículo (de una fila, si se indica), bloqueadas, en orden de creación. Se
     * llama con el artículo ya bloqueado.
     *
     * @return Collection<int, ReservaInventario>
     */
    private function reservasVigentesBloqueadas(Pedido|OrdenProduccion $dueno, ArticuloInventario $articulo, ?Existencia $existencia = null): Collection
    {
        return ReservaInventario::query()
            ->where($this->columnaDueno($dueno), $dueno->getKey())
            ->where('articulo_inventario_id', $articulo->getKey())
            ->when($existencia, fn ($consulta, Existencia $fila) => $consulta->where('existencia_id', $fila->getKey()))
            ->whereIn('estado', EstadoReservaInventario::vigentes())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Consume reservas (FIFO) hasta `cantidad` y devuelve lo que no alcanzaron a cubrir.
     *
     * @param  Collection<int, ReservaInventario>  $reservas
     */
    private function consumirReservas(Collection $reservas, string $cantidad): string
    {
        $restante = $cantidad;

        foreach ($reservas as $reserva) {
            if (! Decimal::esPositivo($restante)) {
                break;
            }

            if (! $reserva->estado->aparta()) {
                continue;
            }

            $reservada = Decimal::normalizar($reserva->cantidad);
            $consumir = Decimal::comparar($reservada, $restante) <= 0 ? $reservada : $restante;
            $this->devolverApartado($reserva, $consumir);
            $restante = Decimal::restar($restante, $consumir);

            $resto = Decimal::restar($reservada, $consumir);
            $reserva->forceFill(Decimal::esPositivo($resto)
                ? ['cantidad' => $resto]
                : ['estado' => EstadoReservaInventario::Consumida, 'vence_en' => null, 'finalizada_en' => now()])->save();
        }

        return $restante;
    }

    /**
     * @param  Collection<int, ReservaInventario>  $reservas
     */
    private function sumaReservas(Collection $reservas): string
    {
        $total = Decimal::normalizar('0');

        foreach ($reservas as $reserva) {
            $total = Decimal::sumar($total, Decimal::normalizar($reserva->cantidad));
        }

        return $total;
    }

    /**
     * Resta lo apartado de la fila de existencias de la reserva (bloqueada). Nunca deja la reserva negativa.
     */
    private function devolverApartado(ReservaInventario $reserva, string $cantidad): void
    {
        /** @var Existencia $existencia */
        $existencia = Existencia::query()->whereKey($reserva->existencia_id)->lockForUpdate()->firstOrFail();
        $nueva = Decimal::restar(Decimal::normalizar($existencia->cantidad_reservada), $cantidad);
        $existencia->forceFill(['cantidad_reservada' => Decimal::comparar($nueva, '0') < 0 ? '0' : $nueva])->save();
    }

    /**
     * Reparto de una salida entre las filas del almacén (artículo ya bloqueado): primero lo reservado por el dueño en
     * cada fila, después lo libre en orden FEFO, sin filas en un conteo físico en curso. Las bajas físicas (que no
     * respetan reservas) pueden tomar también lo reservado. Si no alcanza y el artículo permite negativos, el faltante
     * va a la primera fila (sin ubicación ni lote si el artículo no controla lotes).
     *
     * @return list<array{0: Existencia, 1: string}>
     *
     * @throws ValidationException
     */
    private function asignarSalida(ArticuloInventario $articulo, Almacen $almacen, TipoMovimientoInventario $tipo, string $cantidad, Pedido|OrdenProduccion|null $dueno): array
    {
        $filas = $this->filasAsignables($articulo, $almacen, incluirVencidos: $dueno !== null);
        $enConteo = $this->filasEnConteo($articulo, $almacen);
        $propias = [];

        if ($dueno !== null) {
            foreach ($this->reservasVigentesBloqueadas($dueno, $articulo) as $reserva) {
                $propias[$reserva->existencia_id] = Decimal::sumar($propias[$reserva->existencia_id] ?? '0', Decimal::normalizar($reserva->cantidad));
            }
        }

        $tomado = [];
        $restante = $cantidad;
        $disponible = Decimal::normalizar('0');

        $capacidad = function (Existencia $fila, bool $soloPropia) use ($tipo, $propias): string {
            $existencia = Decimal::normalizar($fila->cantidad);
            $propia = $propias[$fila->id] ?? '0';

            if ($soloPropia) {
                $ajena = Decimal::restar(Decimal::normalizar($fila->cantidad_reservada), $propia);
                $libre = Decimal::restar($existencia, Decimal::comparar($ajena, '0') > 0 ? $ajena : '0');

                return Decimal::comparar($propia, $libre) < 0 ? $propia : $libre;
            }

            if (! $tipo->respetaReservas()) {
                return $existencia;
            }

            $ajena = Decimal::restar(Decimal::normalizar($fila->cantidad_reservada), $propia);

            return Decimal::restar($existencia, Decimal::comparar($ajena, '0') > 0 ? $ajena : '0');
        };

        foreach ([true, false] as $soloPropia) {
            foreach ($filas as $fila) {
                if (! Decimal::esPositivo($restante)) {
                    break 2;
                }

                $vencida = $this->loteVencido($fila->lote);

                if ($soloPropia ? ! isset($propias[$fila->id]) : ($vencida || isset($enConteo["{$fila->clave_ubicacion}:{$fila->clave_lote}"]))) {
                    continue;
                }

                $libre = Decimal::restar($capacidad($fila, $soloPropia), $tomado[$fila->id] ?? '0');

                if (! Decimal::esPositivo($libre)) {
                    continue;
                }

                $porcion = Decimal::comparar($libre, $restante) < 0 ? $libre : $restante;
                $tomado[$fila->id] = Decimal::sumar($tomado[$fila->id] ?? '0', $porcion);
                $restante = Decimal::restar($restante, $porcion);
            }
        }

        foreach ($filas as $fila) {
            $vencida = $this->loteVencido($fila->lote);

            if (! $vencida && ! isset($enConteo["{$fila->clave_ubicacion}:{$fila->clave_lote}"])) {
                $libre = $capacidad($fila, false);
                $disponible = Decimal::sumar($disponible, Decimal::esPositivo($libre) ? $libre : '0');
            }
        }

        if (Decimal::esPositivo($restante)) {
            if (! $articulo->permite_negativo) {
                throw ValidationException::withMessages([
                    'cantidad' => "Existencias insuficientes en {$almacen->nombre}: se requieren {$this->cantidadLegible($cantidad)} y hay {$this->cantidadLegible($disponible)} disponibles.",
                ]);
            }

            if ($articulo->controla_lotes && $filas->isEmpty()) {
                throw ValidationException::withMessages(['lote' => 'El artículo controla lotes y no tiene existencias en este almacén.']);
            }

            $destino = $articulo->controla_lotes ? $filas->first() : $this->existenciaBloqueada($articulo, $almacen, null, null);
            $destino->loadMissing(['ubicacion', 'lote']);
            $filas->push($destino);
            $tomado[$destino->id] = Decimal::sumar($tomado[$destino->id] ?? '0', $restante);
        }

        $reparto = [];

        foreach ($filas->unique('id') as $fila) {
            if (isset($tomado[$fila->id]) && Decimal::esPositivo($tomado[$fila->id])) {
                $reparto[] = [$fila, Decimal::normalizar($tomado[$fila->id])];
            }
        }

        return $reparto;
    }

    /**
     * Filas del artículo en el almacén, bloqueadas, en orden FEFO: lote con caducidad más próxima primero (sin lote o
     * sin caducidad al final), luego el lote más antiguo, la fila sin ubicación y las ubicaciones por id. Se omiten los
     * lotes vencidos salvo que se pidan, y las filas incompatibles con el control de lotes actual del artículo.
     *
     * @return Collection<int, Existencia>
     */
    private function filasAsignables(ArticuloInventario $articulo, Almacen $almacen, bool $incluirVencidos = false): Collection
    {
        $filas = Existencia::query()
            ->where('articulo_inventario_id', $articulo->getKey())
            ->where('almacen_id', $almacen->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $filas->load(['ubicacion', 'lote']);

        return $filas
            // Solo filas que el artículo puede mover hoy: con lote si lo controla, sin lote si no.
            ->filter(fn (Existencia $fila): bool => ($fila->lote_inventario_id !== null) === (bool) $articulo->controla_lotes)
            ->filter(fn (Existencia $fila): bool => $incluirVencidos || ! $this->loteVencido($fila->lote))
            ->sortBy([
                fn (Existencia $a, Existencia $b): int => ($a->lote?->fecha_caducidad?->toDateString() ?? '9999-12-31') <=> ($b->lote?->fecha_caducidad?->toDateString() ?? '9999-12-31'),
                fn (Existencia $a, Existencia $b): int => $a->clave_lote <=> $b->clave_lote,
                fn (Existencia $a, Existencia $b): int => $a->clave_ubicacion <=> $b->clave_ubicacion,
                fn (Existencia $a, Existencia $b): int => $a->id <=> $b->id,
            ])
            ->values();
    }

    private function loteVencido(?LoteInventario $lote): bool
    {
        return $lote?->fecha_caducidad !== null && $lote->fecha_caducidad->toDateString() < $this->hoy();
    }

    private function hoy(): string
    {
        return RangoComercial::diaComercial(CarbonImmutable::now());
    }

    /**
     * Claves `clave_ubicacion:clave_lote` de las filas del artículo en la hoja de un conteo en curso del almacén.
     *
     * @return array<string, bool>
     */
    private function filasEnConteo(ArticuloInventario $articulo, Almacen $almacen): array
    {
        return LineaConteoFisico::query()
            ->where('articulo_inventario_id', $articulo->getKey())
            ->whereHas('conteo', fn ($consulta) => $consulta->where('almacen_id', $almacen->getKey())->where('estado', EstadoConteoFisico::EnConteo))
            ->get(['clave_ubicacion', 'clave_lote'])
            ->mapWithKeys(fn (LineaConteoFisico $linea): array => ["{$linea->clave_ubicacion}:{$linea->clave_lote}" => true])
            ->all();
    }

    /**
     * Ninguna fila de la hoja de un conteo en curso admite movimientos (salvo los ajustes del cierre).
     *
     * @throws ValidationException
     */
    private function asegurarFueraDeConteo(ArticuloInventario $articulo, Almacen $almacen, ?UbicacionAlmacen $ubicacion, ?LoteInventario $lote): void
    {
        $folio = ConteoFisico::query()
            ->where('almacen_id', $almacen->getKey())
            ->where('estado', EstadoConteoFisico::EnConteo)
            ->whereHas('lineas', fn ($consulta) => $consulta
                ->where('articulo_inventario_id', $articulo->getKey())
                ->where('clave_ubicacion', $ubicacion?->getKey() ?? 0)
                ->where('clave_lote', $lote?->getKey() ?? 0))
            ->value('folio');

        if (is_string($folio)) {
            throw ValidationException::withMessages([
                'conteo' => "La existencia de {$this->descripcionExistencia($almacen, $ubicacion, $lote)} está en el conteo físico {$folio}: ciérralo o cancélalo antes de mover existencias de «{$articulo->nombreVisible()}».",
            ]);
        }
    }

    /**
     * Movimientos ya registrados con la clave base o sus piezas `{clave}:p{n}`, en orden.
     *
     * @return list<MovimientoInventario>
     */
    private function piezasRegistradas(string $clave): array
    {
        return array_values(MovimientoInventario::query()
            ->where(fn ($consulta) => $consulta->where('clave_idempotencia', $clave)->orWhere('clave_idempotencia', 'like', addcslashes($clave, '%_\\').':p%'))
            ->orderBy('id')
            ->get()
            ->all());
    }

    private function clavePieza(string $clave, int $indice): string
    {
        return $indice === 0 ? $clave : "{$clave}:p".($indice + 1);
    }

    private function columnaDueno(Pedido|OrdenProduccion $dueno): string
    {
        return $dueno instanceof Pedido ? 'pedido_id' : 'orden_produccion_id';
    }

    /**
     * Compatibilidad: una `salida_venta` cuyo origen es la venta de un pedido consume las reservas de ese pedido.
     */
    private function duenoImplicito(TipoMovimientoInventario $tipo, ?Model $origen): ?Pedido
    {
        if ($tipo !== TipoMovimientoInventario::SalidaVenta || ! $origen instanceof Venta || $origen->pedido_id === null) {
            return null;
        }

        return Pedido::query()->find($origen->pedido_id);
    }

    /**
     * @throws ValidationException
     */
    private function almacenDeReservas(): Almacen
    {
        $almacen = Almacen::query()->where('activo', true)->where('es_predeterminado', true)->first();

        if ($almacen === null) {
            throw ValidationException::withMessages(['almacen' => 'No hay un almacén predeterminado activo para apartar existencias.']);
        }

        return $almacen;
    }

    private function cantidadLegible(string $cantidad): string
    {
        $texto = rtrim(rtrim($cantidad, '0'), '.');

        return $texto === '' || $texto === '-' ? '0' : $texto;
    }

    /**
     * Existencia total del artículo en todos los almacenes.
     */
    public function existenciaTotal(ArticuloInventario $articulo): string
    {
        $total = Existencia::query()->where('articulo_inventario_id', $articulo->getKey())->sum('cantidad');

        return Decimal::normalizar((string) $total);
    }

    /**
     * Existencia del artículo en un almacén (todas sus ubicaciones y lotes).
     */
    public function existenciaEnAlmacen(ArticuloInventario $articulo, Almacen $almacen): string
    {
        $total = Existencia::query()
            ->where('articulo_inventario_id', $articulo->getKey())
            ->where('almacen_id', $almacen->getKey())
            ->sum('cantidad');

        return Decimal::normalizar((string) $total);
    }

    /**
     * La ubicación debe pertenecer al almacén (y estar activa para recibir); el lote debe ser del artículo, y es
     * obligatorio si el artículo controla lotes y prohibido si no.
     */
    private function validarUbicacionYLote(ArticuloInventario $articulo, Almacen $almacen, TipoMovimientoInventario $tipo, ?UbicacionAlmacen $ubicacion, ?LoteInventario $lote): void
    {
        if ($ubicacion !== null) {
            if ($ubicacion->almacen_id !== $almacen->getKey()) {
                throw ValidationException::withMessages(['ubicacion_almacen_id' => "La ubicación {$ubicacion->codigo} no pertenece a {$almacen->nombre}."]);
            }

            if ($tipo->esEntrada() && ! $ubicacion->activo) {
                throw ValidationException::withMessages(['ubicacion_almacen_id' => "La ubicación {$ubicacion->codigo} está inactiva; no puede recibir existencias."]);
            }
        }

        if ($articulo->controla_lotes && $lote === null) {
            throw ValidationException::withMessages(['lote' => 'El artículo controla lotes: indica el lote.']);
        }

        if (! $articulo->controla_lotes && $lote !== null) {
            throw ValidationException::withMessages(['lote' => 'El artículo no controla lotes.']);
        }

        if ($lote !== null && $lote->articulo_inventario_id !== $articulo->getKey()) {
            throw ValidationException::withMessages(['lote' => "El lote {$lote->codigo} no pertenece al artículo."]);
        }
    }

    private function descripcionExistencia(Almacen $almacen, ?UbicacionAlmacen $ubicacion, ?LoteInventario $lote): string
    {
        return $almacen->nombre
            .($ubicacion !== null ? ", ubicación {$ubicacion->codigo}" : '')
            .($lote !== null ? ", lote {$lote->codigo}" : '');
    }

    /**
     * Crea la fila si no existe (la llave única usa las columnas generadas `clave_ubicacion` y `clave_lote`) y la
     * bloquea. El artículo ya está bloqueado, por lo que la fila no cambia entre la lectura y la escritura.
     */
    private function existenciaBloqueada(ArticuloInventario $articulo, Almacen $almacen, ?UbicacionAlmacen $ubicacion, ?LoteInventario $lote): Existencia
    {
        Existencia::query()->insertOrIgnore([
            'almacen_id' => $almacen->getKey(),
            'articulo_inventario_id' => $articulo->getKey(),
            'ubicacion_almacen_id' => $ubicacion?->getKey(),
            'lote_inventario_id' => $lote?->getKey(),
            'cantidad' => 0,
            'cantidad_reservada' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Existencia::query()
            ->where('almacen_id', $almacen->getKey())
            ->where('articulo_inventario_id', $articulo->getKey())
            ->where('clave_ubicacion', $ubicacion?->getKey() ?? 0)
            ->where('clave_lote', $lote?->getKey() ?? 0)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * (existencia_total × costo_actual + cantidad × costo_entrada) / (existencia_total + cantidad).
     * Si la existencia previa es cero o negativa, el costo de la entrada se toma como nuevo promedio.
     */
    private function costoPromedioPonderado(ArticuloInventario $articulo, string $cantidad, string $costoEntrada, string $costoActual): string
    {
        $existenciaPrevia = $this->existenciaTotal($articulo);

        if (Decimal::comparar($existenciaPrevia, '0') <= 0) {
            return $costoEntrada;
        }

        $valorPrevio = Decimal::multiplicar($existenciaPrevia, $costoActual);
        $valorEntrada = Decimal::multiplicar($cantidad, $costoEntrada);

        return Decimal::dividir(
            Decimal::sumar($valorPrevio, $valorEntrada, Decimal::ESCALA_COSTO),
            Decimal::sumar($existenciaPrevia, $cantidad),
        );
    }

    /**
     * @param  string  $cantidadConSigno  Cambio total de la operación (negativo en salidas).
     */
    private function notificarSiCruzaMinimo(ArticuloInventario $articulo, string $cantidadConSigno): void
    {
        $articulo = ArticuloInventario::query()->whereKey($articulo->getKey())->first();

        if ($articulo === null || $articulo->stock_minimo === null) {
            return;
        }

        $minimo = Decimal::normalizar($articulo->stock_minimo);
        $total = $this->existenciaTotal($articulo);
        $totalAnterior = Decimal::restar($total, Decimal::normalizar($cantidadConSigno));

        if (Decimal::comparar($total, $minimo) < 0 && Decimal::comparar($totalAnterior, $minimo) >= 0) {
            DB::afterCommit(fn () => event(new ExistenciaBajoMinimo($articulo, $total)));
        }
    }
}
