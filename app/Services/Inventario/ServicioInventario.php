<?php

namespace App\Services\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Events\ExistenciaBajoMinimo;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Existencia;
use App\Models\MovimientoInventario;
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
 * dos movimientos simultáneos del mismo artículo se serializan. Valoración: costo promedio ponderado global
 * del artículo, expresado en centavos por unidad (DECIMAL 18,6). Idempotencia: `clave_idempotencia` única.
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
    ): MovimientoInventario {
        $cantidad = Decimal::normalizar($cantidad);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        if ($tipo->recalculaCostoPromedio() && $costoUnitario === null) {
            throw ValidationException::withMessages(['costo_unitario' => 'Esta entrada requiere costo unitario.']);
        }

        try {
            $movimiento = $this->registrarEnTransaccion($articulo, $almacen, $tipo, $cantidad, $costoUnitario, $origen, $motivo, $claveIdempotencia, $grupo, $usuario);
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
    ): MovimientoInventario {
        return DB::transaction(function () use ($articulo, $almacen, $tipo, $cantidad, $costoUnitario, $origen, $motivo, $claveIdempotencia, $grupo, $usuario): MovimientoInventario {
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

            $existencia = $this->existenciaBloqueada($articulo, $almacen);
            $cantidadConSigno = $tipo->esEntrada() ? $cantidad : Decimal::negar($cantidad);
            $saldo = Decimal::sumar(Decimal::normalizar($existencia->cantidad), $cantidadConSigno);

            if (! $tipo->esEntrada() && ! $articulo->permite_negativo && Decimal::comparar($saldo, '0') < 0) {
                throw ValidationException::withMessages([
                    'cantidad' => "Existencias insuficientes en {$almacen->nombre}: disponible {$existencia->cantidad}.",
                ]);
            }

            $costoPromedioActual = Decimal::normalizar($articulo->costo_promedio, Decimal::ESCALA_COSTO);
            $costoMovimiento = $costoPromedioActual;
            $costoPromedioNuevo = $costoPromedioActual;

            if ($tipo->recalculaCostoPromedio()) {
                $costoMovimiento = Decimal::normalizar((string) $costoUnitario, Decimal::ESCALA_COSTO);
                $costoPromedioNuevo = $this->costoPromedioPonderado($articulo, $cantidad, $costoMovimiento, $costoPromedioActual);
            }

            $existencia->forceFill(['cantidad' => $saldo])->save();

            if ($costoPromedioNuevo !== $costoPromedioActual) {
                $articulo->forceFill(['costo_promedio' => $costoPromedioNuevo])->save();
            }

            return MovimientoInventario::query()->forceCreate([
                'articulo_inventario_id' => $articulo->id,
                'almacen_id' => $almacen->id,
                'tipo' => $tipo,
                'cantidad' => $cantidadConSigno,
                'costo_unitario' => $costoMovimiento,
                'costo_total_centavos' => Decimal::importeCentavos($cantidadConSigno, $costoMovimiento),
                'saldo_resultante' => $saldo,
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
     * Transfiere entre almacenes con dos movimientos enlazados por `grupo` en una sola transacción.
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
    ): array {
        if ($origen->is($destino)) {
            throw ValidationException::withMessages(['almacen_destino_id' => 'El almacén destino debe ser distinto del origen.']);
        }

        $grupo = (string) Str::uuid();

        return DB::transaction(fn (): array => [
            'salida' => $this->registrar($articulo, $origen, TipoMovimientoInventario::TransferenciaSalida, $cantidad, motivo: $motivo, grupo: $grupo, usuario: $usuario),
            'entrada' => $this->registrar($articulo, $destino, TipoMovimientoInventario::TransferenciaEntrada, $cantidad, motivo: $motivo, grupo: $grupo, usuario: $usuario),
        ]);
    }

    /**
     * Existencia total del artículo en todos los almacenes.
     */
    public function existenciaTotal(ArticuloInventario $articulo): string
    {
        $total = Existencia::query()->where('articulo_inventario_id', $articulo->getKey())->sum('cantidad');

        return Decimal::normalizar((string) $total);
    }

    private function existenciaBloqueada(ArticuloInventario $articulo, Almacen $almacen): Existencia
    {
        Existencia::query()->insertOrIgnore([
            'almacen_id' => $almacen->getKey(),
            'articulo_inventario_id' => $articulo->getKey(),
            'cantidad' => 0,
            'cantidad_reservada' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Existencia::query()
            ->where('almacen_id', $almacen->getKey())
            ->where('articulo_inventario_id', $articulo->getKey())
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
