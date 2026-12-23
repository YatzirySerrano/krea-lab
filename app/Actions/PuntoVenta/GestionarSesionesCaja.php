<?php

namespace App\Actions\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\GestionarTransferenciasInternas;
use App\Actions\Finanzas\RegistrarGasto;
use App\Actions\Finanzas\RegistrarPago;
use App\Enums\DireccionPago;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TipoMovimientoCaja;
use App\Enums\TipoMovimientoFinanciero;
use App\Enums\TipoPago;
use App\Models\Caja;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de una sesión de caja: apertura → entradas/salidas de efectivo → corte y cierre. Todo idempotente por clave
 * y serializado con `lockForUpdate` sobre la caja (apertura) o la sesión (movimientos, ventas y corte).
 *
 * Efectivo esperado = saldo actual de la cuenta de efectivo de la caja (inicial + Σ movimientos financieros). Cada
 * caja tiene su propia cuenta, así que ese saldo es exactamente lo que debe haber en el cajón: fondo, cobros y
 * reembolsos en efectivo, entradas y salidas, y diferencias previas.
 *
 * Diferencias (al abrir o en el corte), registradas en la misma transacción como hecho financiero de la cuenta:
 * - **Faltante** (contado < esperado): gasto operativo de contado `faltantes_caja` (`RegistrarGasto`: documento por
 *   pagar + pago de salida + movimiento). Reduce utilidad operativa y flujo de operación por el mismo importe.
 * - **Sobrante** (contado > esperado): pago de entrada tipo `otro` en la categoría neutra `sobrantes_caja` (sin
 *   sección de flujo). No es venta ni ingreso: el ingreso solo se reconoce con ventas (FINANCIAL_RULES §1 y §3).
 * Después de la diferencia, el saldo de la cuenta es igual al efectivo contado. Una sesión cerrada no se reabre: los
 * errores se corrigen con movimientos auditados (transferencias o cancelaciones en finanzas).
 */
class GestionarSesionesCaja
{
    public function __construct(
        private readonly GestionarTransferenciasInternas $transferencias,
        private readonly RegistrarGasto $gastos,
        private readonly RegistrarPago $pagos,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function abrir(Caja $caja, User $usuario, int $fondoContadoCentavos, string $claveIdempotencia, ?string $notas = null): SesionCaja
    {
        $clave = "apertura:{$claveIdempotencia}";

        if (($existente = SesionCaja::query()->where('clave_apertura', $clave)->first()) !== null) {
            return $existente;
        }

        if ($fondoContadoCentavos < 0) {
            throw ValidationException::withMessages(['fondo' => 'El fondo no puede ser negativo.']);
        }

        try {
            return DB::transaction(function () use ($caja, $usuario, $fondoContadoCentavos, $clave, $notas): SesionCaja {
                /** @var Caja $caja */
                $caja = Caja::query()->whereKey($caja->id)->lockForUpdate()->firstOrFail();

                if (! $caja->activa) {
                    throw ValidationException::withMessages(['caja_id' => 'La caja está inactiva.']);
                }

                if (SesionCaja::query()->where('caja_abierta_id', $caja->id)->exists()) {
                    throw ValidationException::withMessages(['caja_id' => 'La caja ya tiene una sesión abierta.']);
                }

                if (SesionCaja::query()->where('usuario_abierto_id', $usuario->id)->exists()) {
                    throw ValidationException::withMessages(['caja_id' => 'Ya tienes una sesión de caja abierta.']);
                }

                $cuenta = $this->cuentaEfectivo($caja);
                $saldo = $this->saldoActual($cuenta);

                if ($fondoContadoCentavos !== $saldo && ($notas === null || trim($notas) === '')) {
                    throw ValidationException::withMessages([
                        'notas' => 'El fondo contado ($'.Importe::aPesos($fondoContadoCentavos).') no coincide con el saldo de la cuenta ($'.Importe::aPesos($saldo).'). Explica la diferencia o carga el fondo con una transferencia desde finanzas.',
                    ]);
                }

                $ahora = CarbonImmutable::now();
                $sesion = SesionCaja::query()->forceCreate([
                    'folio' => $this->folios->siguiente('sesion_caja'),
                    'caja_id' => $caja->id,
                    'usuario_id' => $usuario->id,
                    'estado' => EstadoSesionCaja::Abierta,
                    'caja_abierta_id' => $caja->id,
                    'usuario_abierto_id' => $usuario->id,
                    'abierta_en' => $ahora,
                    'fondo_inicial_centavos' => $fondoContadoCentavos,
                    'saldo_apertura_centavos' => $saldo,
                    'notas_apertura' => $notas,
                    'clave_apertura' => $clave,
                ]);

                $this->registrarDiferencia($sesion, $cuenta, $fondoContadoCentavos - $saldo, 'apertura', $usuario);

                $this->auditoria->registrar(
                    accion: 'abrir_sesion_caja',
                    modulo: 'punto_venta',
                    entidad: $sesion,
                    valoresNuevos: ['folio' => $sesion->folio, 'caja_id' => $caja->id, 'fondo_inicial_centavos' => $fondoContadoCentavos, 'saldo_apertura_centavos' => $saldo],
                    descripcion: "Apertura de la sesión {$sesion->folio} en {$caja->nombre}",
                    usuario: $usuario,
                );

                return $sesion;
            });
        } catch (UniqueConstraintViolationException $excepcion) {
            return SesionCaja::query()->firstWhere('clave_apertura', $clave)
                ?? throw ValidationException::withMessages(['caja_id' => 'La caja o el usuario ya tienen una sesión abierta.']);
        }
    }

    /**
     * Entrada (de otra cuenta propia a la caja) o salida (de la caja a otra cuenta propia) de efectivo con motivo.
     * Es una transferencia interna: no es ingreso ni gasto.
     *
     * @throws ValidationException
     */
    public function registrarMovimiento(
        SesionCaja $sesion,
        TipoMovimientoCaja $tipo,
        int $montoCentavos,
        CuentaFinanciera $contraparte,
        string $motivo,
        User $usuario,
        string $claveIdempotencia,
    ): MovimientoCaja {
        $clave = "caja:{$claveIdempotencia}";

        if (($existente = MovimientoCaja::query()->where('clave_idempotencia', $clave)->first()) !== null) {
            return $existente;
        }

        if (! in_array($tipo, [TipoMovimientoCaja::Entrada, TipoMovimientoCaja::Salida], true)) {
            throw ValidationException::withMessages(['tipo' => 'Solo se registran entradas o salidas de efectivo.']);
        }

        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($sesion, $tipo, $montoCentavos, $contraparte, $motivo, $usuario, $clave): MovimientoCaja {
            $sesion = $this->bloquearAbierta($sesion);
            $cuenta = $this->cuentaEfectivo($sesion->caja);

            if ($contraparte->is($cuenta)) {
                throw ValidationException::withMessages(['cuenta_contraparte_id' => 'Elige una cuenta distinta de la caja.']);
            }

            if ($tipo === TipoMovimientoCaja::Salida && $montoCentavos > $this->saldoActual($cuenta)) {
                throw ValidationException::withMessages(['monto' => 'La salida excede el efectivo de la caja ($'.Importe::aPesos($this->saldoActual($cuenta)).').']);
            }

            $transferencia = $this->transferencias->registrar(
                $tipo === TipoMovimientoCaja::Salida ? $cuenta : $contraparte,
                $tipo === TipoMovimientoCaja::Salida ? $contraparte : $cuenta,
                $montoCentavos, CarbonImmutable::now(), "{$clave}:transferencia", $usuario,
                "{$tipo->etiqueta()} · {$sesion->folio} · {$motivo}",
            );

            $movimiento = MovimientoCaja::query()->forceCreate([
                'sesion_caja_id' => $sesion->id,
                'tipo' => $tipo,
                'monto_centavos' => $montoCentavos,
                'motivo' => $motivo,
                'cuenta_contraparte_id' => $contraparte->id,
                'transferencia_interna_id' => $transferencia->id,
                'clave_idempotencia' => $clave,
                'creado_por' => $usuario->id,
            ]);

            $this->auditoria->registrar(
                accion: 'movimiento_caja',
                modulo: 'punto_venta',
                entidad: $sesion,
                valoresNuevos: ['tipo' => $tipo->value, 'monto_centavos' => $montoCentavos, 'cuenta_contraparte_id' => $contraparte->id, 'motivo' => $motivo],
                descripcion: "{$tipo->etiqueta()} en la sesión {$sesion->folio}",
                usuario: $usuario,
            );

            return $movimiento;
        });
    }

    /**
     * Corte y cierre. El efectivo contado se toma del arqueo por denominación si se captura (y debe coincidir con el
     * total declarado si también se envía).
     *
     * @param  list<array{denominacion_centavos: int, cantidad: int}>|null  $arqueo
     *
     * @throws ValidationException
     */
    public function cerrar(SesionCaja $sesion, User $usuario, ?int $contadoCentavos, string $claveIdempotencia, ?array $arqueo = null, ?string $notas = null): SesionCaja
    {
        $clave = "cierre:{$claveIdempotencia}";

        if (($existente = SesionCaja::query()->where('clave_cierre', $clave)->first()) !== null) {
            return $existente;
        }

        $contado = $this->contado($contadoCentavos, $arqueo);

        return DB::transaction(function () use ($sesion, $usuario, $contado, $clave, $arqueo, $notas): SesionCaja {
            $sesion = $this->bloquearAbierta($sesion);
            $cuenta = $this->cuentaEfectivo($sesion->caja);
            $esperado = $this->saldoActual($cuenta);
            $diferencia = $contado - $esperado;

            $this->registrarDiferencia($sesion, $cuenta, $diferencia, 'corte', $usuario);

            $sesion->forceFill([
                'estado' => EstadoSesionCaja::Cerrada,
                'caja_abierta_id' => null,
                'usuario_abierto_id' => null,
                'cerrada_en' => CarbonImmutable::now(),
                'cerrada_por' => $usuario->id,
                'efectivo_esperado_centavos' => $esperado,
                'efectivo_contado_centavos' => $contado,
                'diferencia_centavos' => $diferencia,
                'arqueo' => $arqueo,
                'notas_cierre' => $notas,
                'clave_cierre' => $clave,
            ])->save();

            $this->auditoria->registrar(
                accion: 'cerrar_sesion_caja',
                modulo: 'punto_venta',
                entidad: $sesion,
                valoresNuevos: ['folio' => $sesion->folio, 'esperado_centavos' => $esperado, 'contado_centavos' => $contado, 'diferencia_centavos' => $diferencia],
                descripcion: "Corte de la sesión {$sesion->folio}",
                usuario: $usuario,
            );

            return $sesion;
        });
    }

    /**
     * Bloquea la sesión y verifica que siga abierta. Orden de bloqueo: sesión → resto.
     *
     * @throws ValidationException
     */
    public function bloquearAbierta(SesionCaja $sesion): SesionCaja
    {
        /** @var SesionCaja $bloqueada */
        $bloqueada = SesionCaja::query()->with('caja')->whereKey($sesion->id)->lockForUpdate()->firstOrFail();

        if (! $bloqueada->estaAbierta()) {
            throw ValidationException::withMessages(['sesion' => "La sesión {$bloqueada->folio} ya está cerrada."]);
        }

        return $bloqueada;
    }

    /**
     * Saldo actual de la cuenta (inicial + Σ de todos sus movimientos), sin corte de fecha.
     */
    public function saldoActual(CuentaFinanciera $cuenta): int
    {
        $movimientos = (int) DB::table('movimientos_financieros')
            ->where('cuenta_financiera_id', $cuenta->id)
            ->selectRaw('COALESCE(SUM(CASE WHEN tipo = ? THEN monto_centavos ELSE -monto_centavos END), 0) AS total', [TipoMovimientoFinanciero::Entrada->value])
            ->value('total');

        return $cuenta->saldo_inicial_centavos + $movimientos;
    }

    private function cuentaEfectivo(Caja $caja): CuentaFinanciera
    {
        /** @var CuentaFinanciera $cuenta */
        $cuenta = CuentaFinanciera::query()->findOrFail($caja->cuenta_efectivo_id);

        if (! $cuenta->activa) {
            throw ValidationException::withMessages(['caja_id' => "La cuenta de efectivo «{$cuenta->nombre}» está inactiva."]);
        }

        return $cuenta;
    }

    /**
     * @param  list<array{denominacion_centavos: int, cantidad: int}>|null  $arqueo
     *
     * @throws ValidationException
     */
    private function contado(?int $declarado, ?array $arqueo): int
    {
        if ($arqueo === null || $arqueo === []) {
            if ($declarado === null || $declarado < 0) {
                throw ValidationException::withMessages(['contado' => 'Captura el efectivo contado.']);
            }

            return $declarado;
        }

        $suma = 0;

        foreach ($arqueo as $indice => $fila) {
            if ($fila['denominacion_centavos'] <= 0 || $fila['cantidad'] < 0) {
                throw ValidationException::withMessages(["arqueo.{$indice}" => 'Denominación o cantidad inválida.']);
            }

            $suma += $fila['denominacion_centavos'] * $fila['cantidad'];
        }

        if ($declarado !== null && $declarado !== $suma) {
            throw ValidationException::withMessages(['contado' => 'El total contado no coincide con el arqueo ($'.Importe::aPesos($suma).').']);
        }

        return $suma;
    }

    /**
     * @param  'apertura'|'corte'  $momento
     */
    private function registrarDiferencia(SesionCaja $sesion, CuentaFinanciera $cuenta, int $diferencia, string $momento, User $usuario): void
    {
        if ($diferencia === 0) {
            return;
        }

        $clave = "sesion_caja:{$sesion->id}:{$momento}";
        $monto = abs($diferencia);
        $descripcion = ($diferencia < 0 ? 'Faltante' : 'Sobrante')." de caja al {$momento} · {$sesion->folio}";
        $pagoId = null;
        $documentoId = null;

        if ($diferencia < 0) {
            $documento = $this->gastos->ejecutar(
                CategoriaFinanciera::sistema('faltantes_caja'), $descripcion, CarbonImmutable::now(), $monto, 0, $usuario,
                pagoContado: ['cuenta' => $cuenta, 'metodo' => MetodoPago::Efectivo, 'clave_idempotencia' => "{$clave}:pago"],
                origen: $sesion, claveIdempotencia: "{$clave}:documento",
            );
            $documentoId = $documento->id;
        } else {
            $pagoId = $this->pagos->ejecutar(
                TipoPago::Otro, DireccionPago::Entrada, $cuenta, MetodoPago::Efectivo, $monto, CarbonImmutable::now(), "{$clave}:pago",
                CategoriaFinanciera::sistema('sobrantes_caja'), $usuario, referencia: $sesion->folio, notas: $descripcion, porAplicar: false,
            )->id;
        }

        MovimientoCaja::query()->forceCreate([
            'sesion_caja_id' => $sesion->id,
            'tipo' => $diferencia < 0 ? TipoMovimientoCaja::Faltante : TipoMovimientoCaja::Sobrante,
            'monto_centavos' => $monto,
            'motivo' => $descripcion,
            'pago_id' => $pagoId,
            'documento_saldo_id' => $documentoId,
            'clave_idempotencia' => $clave,
            'creado_por' => $usuario->id,
        ]);
    }
}
