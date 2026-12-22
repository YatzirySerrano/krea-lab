<?php

namespace App\Services\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Events\ExistenciaBajoMinimo;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Existencia;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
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
 */
class ServicioInventario
{
    /**
     * @param  string  $cantidad  Cantidad positiva; el signo lo determina el tipo.
     * @param  string|null  $costoUnitario  Centavos por unidad. Requerido en entradas que recalculan el costo promedio.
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
    ): MovimientoInventario {
        $cantidad = Decimal::normalizar($cantidad);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        if ($tipo->recalculaCostoPromedio() && $costoUnitario === null) {
            throw ValidationException::withMessages(['costo_unitario' => 'Esta entrada requiere costo unitario.']);
        }

        try {
            $movimiento = $this->registrarEnTransaccion($articulo, $almacen, $tipo, $cantidad, $costoUnitario, $origen, $motivo, $claveIdempotencia, $grupo, $usuario, $ubicacion, $lote);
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
            $this->notificarSiCruzaMinimo($movimiento);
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
    ): MovimientoInventario {
        return DB::transaction(function () use ($articulo, $almacen, $tipo, $cantidad, $costoUnitario, $origen, $motivo, $claveIdempotencia, $grupo, $usuario, $ubicacion, $lote): MovimientoInventario {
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

            $this->validarUbicacionYLote($articulo, $almacen, $tipo, $ubicacion, $lote);

            $existencia = $this->existenciaBloqueada($articulo, $almacen, $ubicacion, $lote);
            $cantidadConSigno = $tipo->esEntrada() ? $cantidad : Decimal::negar($cantidad);
            $saldoExistencia = Decimal::sumar(Decimal::normalizar($existencia->cantidad), $cantidadConSigno);

            if (! $tipo->esEntrada() && ! $articulo->permite_negativo && Decimal::comparar($saldoExistencia, '0') < 0) {
                throw ValidationException::withMessages([
                    'cantidad' => "Existencias insuficientes en {$this->descripcionExistencia($almacen, $ubicacion, $lote)}: disponible {$existencia->cantidad}.",
                ]);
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
            ]);
        });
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

    private function notificarSiCruzaMinimo(MovimientoInventario $movimiento): void
    {
        $articulo = $movimiento->articulo;

        if ($articulo === null || $articulo->stock_minimo === null) {
            return;
        }

        $minimo = Decimal::normalizar($articulo->stock_minimo);
        $total = $this->existenciaTotal($articulo);
        $totalAnterior = Decimal::restar($total, Decimal::normalizar($movimiento->cantidad));

        if (Decimal::comparar($total, $minimo) < 0 && Decimal::comparar($totalAnterior, $minimo) >= 0) {
            DB::afterCommit(fn () => event(new ExistenciaBajoMinimo($articulo, $total)));
        }
    }
}
