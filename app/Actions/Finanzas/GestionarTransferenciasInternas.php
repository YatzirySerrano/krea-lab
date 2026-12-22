<?php

namespace App\Actions\Finanzas;

use App\Enums\EstadoTransferencia;
use App\Enums\TipoMovimientoFinanciero;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\TransferenciaInterna;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transferencias entre cuentas propias (banco → caja, liquidación de Openpay → banco): exactamente dos
 * movimientos (salida y entrada) en la categoría neutra `transferencias_internas`. Sin efecto en resultados ni en
 * el flujo consolidado. Cancelar crea una transferencia inversa con sus dos movimientos de reversa.
 */
class GestionarTransferenciasInternas
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly RegistrarMovimientoFinanciero $movimientos,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function registrar(
        CuentaFinanciera $origen,
        CuentaFinanciera $destino,
        int $montoCentavos,
        CarbonInterface $fecha,
        string $claveIdempotencia,
        User $usuario,
        ?string $motivo = null,
    ): TransferenciaInterna {
        if (($existente = TransferenciaInterna::query()->where('clave_idempotencia', $claveIdempotencia)->first()) !== null) {
            return $existente;
        }

        if ($origen->is($destino)) {
            throw ValidationException::withMessages(['cuenta_destino_id' => 'La cuenta destino debe ser distinta de la de origen.']);
        }

        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto debe ser mayor que cero.']);
        }

        if (! $origen->activa || ! $destino->activa) {
            throw ValidationException::withMessages(['cuenta_origen_id' => 'Ambas cuentas deben estar activas.']);
        }

        try {
            return DB::transaction(function () use ($origen, $destino, $montoCentavos, $fecha, $claveIdempotencia, $usuario, $motivo): TransferenciaInterna {
                $periodo = $this->periodos->ejecutar($fecha);
                $categoria = CategoriaFinanciera::sistema('transferencias_internas');

                $transferencia = TransferenciaInterna::query()->forceCreate([
                    'folio' => $this->folios->siguiente('transferencia_interna'),
                    'cuenta_origen_id' => $origen->id,
                    'cuenta_destino_id' => $destino->id,
                    'monto_centavos' => $montoCentavos,
                    'fecha' => $fecha,
                    'motivo' => $motivo,
                    'estado' => EstadoTransferencia::Procesada,
                    'periodo_financiero_id' => $periodo->id,
                    'clave_idempotencia' => $claveIdempotencia,
                    'creado_por' => $usuario->id,
                ]);

                $this->movimientos->ejecutar($transferencia, $origen, TipoMovimientoFinanciero::Salida, $montoCentavos, $fecha, $categoria, $periodo, usuario: $usuario);
                $this->movimientos->ejecutar($transferencia, $destino, TipoMovimientoFinanciero::Entrada, $montoCentavos, $fecha, $categoria, $periodo, usuario: $usuario);

                $this->auditoria->registrar(
                    accion: 'registrar_transferencia',
                    modulo: 'finanzas',
                    entidad: $transferencia,
                    valoresNuevos: ['folio' => $transferencia->folio, 'origen' => $origen->id, 'destino' => $destino->id, 'monto_centavos' => $montoCentavos],
                    descripcion: "Transferencia {$transferencia->folio}",
                    usuario: $usuario,
                );

                return $transferencia;
            });
        } catch (UniqueConstraintViolationException $excepcion) {
            return TransferenciaInterna::query()->where('clave_idempotencia', $claveIdempotencia)->firstOr(fn () => throw $excepcion);
        }
    }

    /**
     * @throws ValidationException
     */
    public function cancelar(TransferenciaInterna $transferencia, string $motivo, User $usuario): TransferenciaInterna
    {
        return DB::transaction(function () use ($transferencia, $motivo, $usuario): TransferenciaInterna {
            $ahora = CarbonImmutable::now();
            $periodo = $this->periodos->ejecutar($ahora);

            /** @var TransferenciaInterna $transferencia */
            $transferencia = TransferenciaInterna::query()->whereKey($transferencia->id)->lockForUpdate()->firstOrFail();

            if ($transferencia->estado !== EstadoTransferencia::Procesada || $transferencia->revierte_a_id !== null) {
                throw ValidationException::withMessages(['estado' => 'La transferencia ya está cancelada.']);
            }

            $reversa = TransferenciaInterna::query()->forceCreate([
                'folio' => $transferencia->folio.'-R',
                'cuenta_origen_id' => $transferencia->cuenta_destino_id,
                'cuenta_destino_id' => $transferencia->cuenta_origen_id,
                'monto_centavos' => $transferencia->monto_centavos,
                'fecha' => $ahora,
                'motivo' => mb_substr("Reversa: {$motivo}", 0, 500),
                'estado' => EstadoTransferencia::Cancelada,
                'periodo_financiero_id' => $periodo->id,
                'clave_idempotencia' => "reversa:transferencia:{$transferencia->id}",
                'revierte_a_id' => $transferencia->id,
                'creado_por' => $usuario->id,
            ]);

            foreach ($transferencia->movimientos()->get() as $movimiento) {
                $this->movimientos->ejecutar(
                    $reversa, $movimiento->cuenta, $movimiento->tipo->opuesto(), $movimiento->monto_centavos, $ahora,
                    $movimiento->categoria, $periodo, $movimiento, $usuario,
                );
            }

            $transferencia->forceFill([
                'estado' => EstadoTransferencia::Cancelada,
                'motivo_cancelacion' => $motivo,
                'cancelado_por' => $usuario->id,
                'cancelado_en' => $ahora,
            ])->save();

            $this->auditoria->registrar(
                accion: 'cancelar_transferencia',
                modulo: 'finanzas',
                entidad: $transferencia,
                valoresNuevos: ['estado' => EstadoTransferencia::Cancelada->value, 'reversa' => $reversa->folio],
                descripcion: "Cancelación de la transferencia {$transferencia->folio}",
                motivo: $motivo,
                usuario: $usuario,
            );

            return $transferencia;
        });
    }
}
