<?php

namespace App\Actions\Finanzas;

use App\Actions\Comercial\ActualizarEstadoPagoPedido;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Enums\DireccionPago;
use App\Enums\EstadoPago;
use App\Enums\EstadoReembolso;
use App\Enums\MetodoPago;
use App\Enums\MotivoReembolso;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\IntentoPago;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reembolso total o parcial de un cobro (FINANCIAL_RULES §5.3). Genera un pago de salida `reembolso_cliente`
 * con su movimiento. Σ reembolsos de un pago ≤ su monto.
 *
 * - Sin nota de crédito (antes de reconocer la venta): reduce el saldo no aplicado del cobro (anticipo); no puede
 *   excederlo y no afecta resultados.
 * - Con nota de crédito (después de reconocer): el pago de salida se aplica al documento negativo de la nota hasta
 *   su saldo; la reducción de ventas ya la hizo la nota.
 * - Cobros por pasarela: un solo reembolso por cargo hasta verificar parciales en sandbox (docs/OPENPAY.md §6.1).
 * - Idempotente por `clave_idempotencia` del pago de salida e `id_reembolso_pasarela` (único).
 * - Conciliación con la pasarela: guarda `intento_pago_id` (el indicado, que debe ser el del cobro, o el del cobro) e
 *   `id_reembolso_pasarela`; este último solo se admite en cobros hechos por la pasarela.
 *
 * La autorización (`finanzas.reembolsos.autorizar`) la verifica quien invoca (controlador, job de conciliación).
 */
class RegistrarReembolso
{
    public function __construct(
        private readonly RegistrarPago $pagos,
        private readonly AplicarPago $aplicar,
        private readonly ActualizarEstadoPagoPedido $estadoPago,
        private readonly RegistrarEventoPedido $eventos,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(
        Pago $pagoOrigen,
        int $montoCentavos,
        MotivoReembolso $motivo,
        User $autorizadoPor,
        string $claveIdempotencia,
        ?NotaCredito $notaCredito = null,
        ?CuentaFinanciera $cuenta = null,
        ?MetodoPago $metodo = null,
        ?string $idReembolsoPasarela = null,
        ?string $descripcion = null,
        ?CarbonInterface $fecha = null,
        ?IntentoPago $intentoPago = null,
    ): Reembolso {
        $previo = $this->previo($claveIdempotencia, $idReembolsoPasarela);

        if ($previo !== null) {
            return $previo;
        }

        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto del reembolso debe ser mayor que cero.']);
        }

        $idReembolsoPasarela = $idReembolsoPasarela !== null && trim($idReembolsoPasarela) !== '' ? trim($idReembolsoPasarela) : null;

        return DB::transaction(function () use ($pagoOrigen, $montoCentavos, $motivo, $autorizadoPor, $claveIdempotencia, $notaCredito, $cuenta, $metodo, $idReembolsoPasarela, $descripcion, $fecha, $intentoPago): Reembolso {
            $fecha ??= CarbonImmutable::now();
            $pedido = $pagoOrigen->pedido_id !== null
                ? Pedido::query()->whereKey($pagoOrigen->pedido_id)->lockForUpdate()->first()
                : null;

            /** @var Pago $origen */
            $origen = Pago::query()->whereKey($pagoOrigen->id)->lockForUpdate()->firstOrFail();
            $this->validarOrigen($origen, $montoCentavos);
            $this->validarPasarela($origen, $intentoPago, $idReembolsoPasarela);

            $documento = $notaCredito !== null ? $this->documentoDeNota($notaCredito, $origen) : null;

            if ($documento === null && $montoCentavos > $origen->saldo_no_aplicado_centavos) {
                throw ValidationException::withMessages([
                    'monto' => 'El reembolso excede el anticipo disponible del cobro. Si la venta ya se reconoció, emite primero una nota de crédito por el mismo importe.',
                ]);
            }

            if ($documento !== null && $montoCentavos > abs($documento->saldo_centavos)) {
                throw ValidationException::withMessages(['monto' => 'El reembolso excede el saldo pendiente de la nota de crédito.']);
            }

            $pagoSalida = $this->pagos->ejecutar(
                TipoPago::ReembolsoCliente, DireccionPago::Salida, $cuenta ?? $origen->cuenta, $metodo ?? $origen->metodo,
                $montoCentavos, $fecha, $claveIdempotencia,
                $documento !== null ? $documento->categoria : CategoriaFinanciera::sistema('anticipos_clientes'),
                $autorizadoPor, $pedido,
                contraparte: $origen->contraparte_type !== null ? $origen->contraparte : null,
                referencia: $origen->folio,
                porAplicar: $documento !== null,
            );

            if ($documento !== null) {
                $this->aplicar->ejecutar($pagoSalida, $documento, $montoCentavos, $fecha, $autorizadoPor);
            } else {
                $origen->forceFill(['saldo_no_aplicado_centavos' => $origen->saldo_no_aplicado_centavos - $montoCentavos])->save();
            }

            $reembolso = Reembolso::query()->forceCreate([
                'pago_origen_id' => $origen->id,
                'pago_salida_id' => $pagoSalida->id,
                'nota_credito_id' => $notaCredito?->id,
                'intento_pago_id' => $intentoPago->id ?? $origen->intento_pago_id,
                'monto_centavos' => $montoCentavos,
                'motivo' => $motivo,
                'descripcion' => $descripcion,
                'id_reembolso_pasarela' => $idReembolsoPasarela,
                'estado' => EstadoReembolso::Procesado,
                'autorizado_por' => $autorizadoPor->id,
            ]);

            $this->auditoria->registrar(
                accion: 'reembolsar',
                modulo: 'finanzas',
                entidad: $reembolso,
                valoresNuevos: ['pago_origen' => $origen->folio, 'monto_centavos' => $montoCentavos, 'motivo' => $motivo->value, 'nota_credito_id' => $notaCredito?->id, 'intento_pago_id' => $intentoPago->id ?? $origen->intento_pago_id, 'id_reembolso_pasarela' => $idReembolsoPasarela],
                descripcion: "Reembolso de {$origen->folio}",
                motivo: $descripcion,
                usuario: $autorizadoPor,
            );

            if ($pedido !== null) {
                $this->eventos->ejecutar($pedido, 'reembolso', "Reembolso {$pagoSalida->folio} ({$motivo->etiqueta()})", $autorizadoPor, datos: ['reembolso_id' => $reembolso->id, 'monto_centavos' => $montoCentavos]);
                $this->estadoPago->ejecutar($pedido, $autorizadoPor);
            }

            return $reembolso;
        });
    }

    private function previo(string $clave, ?string $idPasarela): ?Reembolso
    {
        if ($idPasarela !== null && ($reembolso = Reembolso::query()->where('id_reembolso_pasarela', $idPasarela)->first()) !== null) {
            return $reembolso;
        }

        $pagoSalida = Pago::query()->where('clave_idempotencia', $clave)->first();

        return $pagoSalida === null ? null : Reembolso::query()->where('pago_salida_id', $pagoSalida->id)->first();
    }

    private function validarOrigen(Pago $origen, int $monto): void
    {
        if ($origen->tipo !== TipoPago::CobroCliente || $origen->direccion !== DireccionPago::Entrada || $origen->estado !== EstadoPago::Registrado) {
            throw ValidationException::withMessages(['pago' => 'Solo se reembolsan cobros a clientes registrados.']);
        }

        $previos = Reembolso::query()->where('pago_origen_id', $origen->id)->where('estado', '!=', EstadoReembolso::Fallido);

        if ($origen->intento_pago_id !== null && (clone $previos)->exists()) {
            throw ValidationException::withMessages(['pago' => 'Los cobros por pasarela admiten un solo reembolso hasta verificar reembolsos parciales en sandbox.']);
        }

        if ((int) $previos->sum('monto_centavos') + $monto > $origen->monto_centavos) {
            throw ValidationException::withMessages(['monto' => 'La suma de reembolsos excede el monto del cobro.']);
        }
    }

    /**
     * El intento indicado debe ser el del cobro (el cobro por pasarela lo liga en `pagos.intento_pago_id`), y un id de
     * reembolso de la pasarela solo tiene sentido para un cobro hecho por la pasarela.
     *
     * @throws ValidationException
     */
    private function validarPasarela(Pago $origen, ?IntentoPago $intento, ?string $idReembolsoPasarela): void
    {
        if ($intento !== null && $origen->intento_pago_id !== $intento->id) {
            throw ValidationException::withMessages(['intento_pago_id' => 'El intento de pago no corresponde al cobro que se reembolsa.']);
        }

        if ($idReembolsoPasarela !== null && $origen->intento_pago_id === null) {
            throw ValidationException::withMessages(['id_reembolso_pasarela' => 'Solo los cobros por la pasarela llevan id de reembolso de la pasarela.']);
        }
    }

    private function documentoDeNota(NotaCredito $nota, Pago $origen): DocumentoSaldo
    {
        $nota->loadMissing('venta');

        if ($origen->pedido_id !== null && $nota->venta->pedido_id !== $origen->pedido_id) {
            throw ValidationException::withMessages(['nota_credito_id' => 'La nota de crédito no corresponde al pedido del cobro.']);
        }

        /** @var DocumentoSaldo $documento */
        $documento = DocumentoSaldo::query()
            ->with('categoria')
            ->where('naturaleza', NaturalezaDocumento::PorCobrar)
            ->where('origen_type', $nota->getMorphClass())
            ->where('origen_id', $nota->id)
            ->lockForUpdate()
            ->firstOrFail();

        return $documento;
    }
}
