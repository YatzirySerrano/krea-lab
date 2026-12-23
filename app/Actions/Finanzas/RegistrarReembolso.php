<?php

namespace App\Actions\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\ActualizarEstadoPagoPedido;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Actions\PuntoVenta\GestionarSesionesCaja;
use App\Enums\DireccionPago;
use App\Enums\EstadoAplicacion;
use App\Enums\EstadoPago;
use App\Enums\EstadoReembolso;
use App\Enums\MetodoPago;
use App\Enums\MotivoReembolso;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Enums\TipoPagoMostrador;
use App\Models\AplicacionPago;
use App\Models\Caja;
use App\Models\CategoriaFinanciera;
use App\Models\Cliente;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\IntentoPago;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\PagoSesionCaja;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\Venta;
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
 *   su saldo; la reducción de ventas ya la hizo la nota. La nota debe ser del mismo cliente y de la misma venta que
 *   el cobro (el cobro es del pedido de la venta o está aplicado a su documento), también en mostrador.
 * - Cobros por pasarela: un solo reembolso por cargo hasta verificar parciales en sandbox (docs/OPENPAY.md §6.1).
 * - Idempotente por `clave_idempotencia` del pago de salida e `id_reembolso_pasarela` (único).
 * - Efectivo de una caja de punto de venta: el dinero sale del cajón, así que el reembolso pasa por la sesión abierta
 *   de esa caja (valida el efectivo disponible y registra el `PagoSesionCaja` de la venta de mostrador del cobro). Sin
 *   sesión abierta, o si el cobro no fue de mostrador, se rechaza: se elige otra cuenta. Quien ya asienta el
 *   movimiento en su sesión (cancelación de mostrador) la pasa en `sesionCaja`.
 * - Reembolso en dos pasos para la pasarela (`reservar` → llamada externa → `completar`): la reserva valida todo con
 *   el cobro bloqueado y deja el reembolso `solicitado` (cuenta para Σ y para «uno por cargo»); `completar` registra el
 *   pago de salida y lo pasa a `procesado`. Si falla, el reembolso sigue `solicitado` y se puede reintentar.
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
        private readonly GestionarSesionesCaja $sesiones,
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
        ?SesionCaja $sesionCaja = null,
    ): Reembolso {
        $previo = $this->previo($claveIdempotencia, $idReembolsoPasarela);

        if ($previo !== null) {
            return $previo;
        }

        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto del reembolso debe ser mayor que cero.']);
        }

        $idReembolsoPasarela = $this->normalizarId($idReembolsoPasarela);

        return DB::transaction(function () use ($pagoOrigen, $montoCentavos, $motivo, $autorizadoPor, $claveIdempotencia, $notaCredito, $cuenta, $metodo, $idReembolsoPasarela, $descripcion, $fecha, $intentoPago, $sesionCaja): Reembolso {
            $fecha ??= CarbonImmutable::now();
            [$pedido, $origen] = $this->bloquear($pagoOrigen);
            $documento = $this->validar($origen, $montoCentavos, $notaCredito, $intentoPago);

            $pagoSalida = $this->registrarSalida($origen, $pedido, $documento, $montoCentavos, $autorizadoPor, $claveIdempotencia, $cuenta, $metodo, $fecha, $sesionCaja);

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

            $this->cerrar($reembolso, $origen, $pedido, $pagoSalida, $autorizadoPor);

            return $reembolso;
        });
    }

    /**
     * Primer paso del reembolso en la pasarela: con el pedido y el cobro bloqueados valida exactamente las mismas
     * reglas que `ejecutar` y deja el reembolso `solicitado`, sin pago de salida. Idempotente por clave de solicitud.
     *
     * @throws ValidationException
     */
    public function reservar(
        Pago $pagoOrigen,
        int $montoCentavos,
        MotivoReembolso $motivo,
        User $autorizadoPor,
        string $claveIdempotencia,
        ?NotaCredito $notaCredito = null,
        ?string $descripcion = null,
        ?IntentoPago $intentoPago = null,
    ): Reembolso {
        if (($previo = Reembolso::query()->where('clave_idempotencia', $claveIdempotencia)->first()) !== null) {
            return $previo;
        }

        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto del reembolso debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($pagoOrigen, $montoCentavos, $motivo, $autorizadoPor, $claveIdempotencia, $notaCredito, $descripcion, $intentoPago): Reembolso {
            [, $origen] = $this->bloquear($pagoOrigen);
            $this->validar($origen, $montoCentavos, $notaCredito, $intentoPago);

            $reembolso = Reembolso::query()->forceCreate([
                'pago_origen_id' => $origen->id,
                'pago_salida_id' => null,
                'nota_credito_id' => $notaCredito?->id,
                'intento_pago_id' => $intentoPago->id ?? $origen->intento_pago_id,
                'monto_centavos' => $montoCentavos,
                'motivo' => $motivo,
                'descripcion' => $descripcion,
                'estado' => EstadoReembolso::Solicitado,
                'clave_idempotencia' => $claveIdempotencia,
                'autorizado_por' => $autorizadoPor->id,
            ]);

            $this->auditoria->registrar(
                accion: 'solicitar_reembolso',
                modulo: 'finanzas',
                entidad: $reembolso,
                valoresNuevos: ['pago_origen' => $origen->folio, 'monto_centavos' => $montoCentavos, 'motivo' => $motivo->value, 'nota_credito_id' => $notaCredito?->id, 'estado' => EstadoReembolso::Solicitado->value],
                descripcion: "Reembolso solicitado de {$origen->folio}",
                motivo: $descripcion,
                usuario: $autorizadoPor,
            );

            return $reembolso;
        });
    }

    /**
     * La pasarela confirmó el reembolso: se guarda su id antes de intentar el registro contable, para no perder el
     * rastro si el registro falla.
     */
    public function anotarConfirmacionPasarela(Reembolso $reembolso, ?string $idReembolsoPasarela, User $usuario): Reembolso
    {
        $id = $this->normalizarId($idReembolsoPasarela);

        if ($id !== null && $reembolso->id_reembolso_pasarela === null) {
            $reembolso->forceFill(['id_reembolso_pasarela' => $id])->save();
        }

        $this->auditoria->registrar(
            accion: 'reembolso_confirmado_pasarela',
            modulo: 'finanzas',
            entidad: $reembolso,
            valoresNuevos: ['id_reembolso_pasarela' => $id, 'monto_centavos' => $reembolso->monto_centavos],
            descripcion: "La pasarela aplicó el reembolso #{$reembolso->id}",
            usuario: $usuario,
        );

        return $reembolso;
    }

    /**
     * Segundo paso: registra el pago de salida de un reembolso `solicitado` y lo pasa a `procesado`. Idempotente.
     *
     * @throws ValidationException
     */
    public function completar(Reembolso $reservado, User $usuario, ?CarbonInterface $fecha = null): Reembolso
    {
        return DB::transaction(function () use ($reservado, $usuario, $fecha): Reembolso {
            $fecha ??= CarbonImmutable::now();
            [$pedido, $origen] = $this->bloquear($reservado->pagoOrigen()->firstOrFail());

            /** @var Reembolso $reembolso */
            $reembolso = Reembolso::query()->whereKey($reservado->id)->lockForUpdate()->firstOrFail();

            if ($reembolso->estado === EstadoReembolso::Procesado) {
                return $reembolso;
            }

            if ($reembolso->estado !== EstadoReembolso::Solicitado) {
                throw ValidationException::withMessages(['reembolso' => 'El reembolso ya no está pendiente.']);
            }

            $nota = $reembolso->nota_credito_id !== null ? NotaCredito::query()->find($reembolso->nota_credito_id) : null;
            $intento = $reembolso->intento_pago_id !== null ? IntentoPago::query()->find($reembolso->intento_pago_id) : null;
            $documento = $this->validar($origen, $reembolso->monto_centavos, $nota, $intento, excluir: $reembolso);

            $pagoSalida = $this->registrarSalida($origen, $pedido, $documento, $reembolso->monto_centavos, $usuario, "reembolso:{$reembolso->id}:salida", null, null, $fecha, null);
            $reembolso->forceFill(['pago_salida_id' => $pagoSalida->id, 'estado' => EstadoReembolso::Procesado])->save();

            $this->cerrar($reembolso, $origen, $pedido, $pagoSalida, $usuario);

            return $reembolso;
        });
    }

    /**
     * La pasarela rechazó el reembolso: deja de contar para Σ y para «uno por cargo».
     */
    public function marcarFallido(Reembolso $reembolso, string $motivo, User $usuario): Reembolso
    {
        if ($reembolso->estado !== EstadoReembolso::Solicitado) {
            return $reembolso;
        }

        $reembolso->forceFill(['estado' => EstadoReembolso::Fallido])->save();
        $this->auditoria->registrar(
            accion: 'reembolso_fallido',
            modulo: 'finanzas',
            entidad: $reembolso,
            valoresAnteriores: ['estado' => EstadoReembolso::Solicitado->value],
            valoresNuevos: ['estado' => EstadoReembolso::Fallido->value],
            descripcion: "Reembolso #{$reembolso->id} no aplicado",
            motivo: mb_substr($motivo, 0, 500),
            usuario: $usuario,
        );

        return $reembolso;
    }

    /**
     * Si la nota de crédito puede liquidarse con el cobro: mismo cliente y misma venta (el cobro es del pedido de la
     * venta o está aplicado a su documento por cobrar). Null = corresponde; si no, el motivo.
     */
    public static function motivoNotaNoCorresponde(NotaCredito $nota, Pago $origen): ?string
    {
        /** @var Venta $venta */
        $venta = $nota->venta()->firstOrFail();
        $clienteCobro = $origen->contraparte_type === (new Cliente)->getMorphClass() ? (int) $origen->contraparte_id : null;

        if ($nota->cliente_id !== $clienteCobro) {
            return 'La nota de crédito es de otro cliente que el cobro.';
        }

        $delPedido = $origen->pedido_id !== null && $venta->pedido_id === $origen->pedido_id;
        $documentoVenta = DocumentoSaldo::query()->where('origen_type', $venta->getMorphClass())->where('origen_id', $venta->id)->value('id');
        $aplicado = $documentoVenta !== null && AplicacionPago::query()
            ->where('pago_id', $origen->id)
            ->where('documento_saldo_id', $documentoVenta)
            ->where('estado', EstadoAplicacion::Activa)
            ->exists();

        return $delPedido || $aplicado ? null : 'La nota de crédito no corresponde a la venta del cobro.';
    }

    private function previo(string $clave, ?string $idPasarela): ?Reembolso
    {
        if ($idPasarela !== null && ($reembolso = Reembolso::query()->where('id_reembolso_pasarela', $idPasarela)->first()) !== null) {
            return $reembolso;
        }

        $pagoSalida = Pago::query()->where('clave_idempotencia', $clave)->first();

        return $pagoSalida === null ? null : Reembolso::query()->where('pago_salida_id', $pagoSalida->id)->first();
    }

    private function normalizarId(?string $id): ?string
    {
        return $id !== null && trim($id) !== '' ? trim($id) : null;
    }

    /**
     * Orden de bloqueo: pedido → cobro.
     *
     * @return array{0: Pedido|null, 1: Pago}
     */
    private function bloquear(Pago $pagoOrigen): array
    {
        $pedido = $pagoOrigen->pedido_id !== null
            ? Pedido::query()->whereKey($pagoOrigen->pedido_id)->lockForUpdate()->first()
            : null;

        /** @var Pago $origen */
        $origen = Pago::query()->whereKey($pagoOrigen->id)->lockForUpdate()->firstOrFail();

        return [$pedido, $origen];
    }

    /**
     * Reglas del reembolso con el cobro bloqueado. Devuelve el documento negativo de la nota (null = contra anticipo).
     *
     * @throws ValidationException
     */
    private function validar(Pago $origen, int $monto, ?NotaCredito $nota, ?IntentoPago $intento, ?Reembolso $excluir = null): ?DocumentoSaldo
    {
        $this->validarOrigen($origen, $monto, $excluir);
        $this->validarPasarela($origen, $intento);

        $documento = $nota !== null ? $this->documentoDeNota($nota, $origen) : null;

        if ($documento === null && $monto > $origen->saldo_no_aplicado_centavos) {
            throw ValidationException::withMessages([
                'monto' => 'El reembolso excede el anticipo disponible del cobro. Si la venta ya se reconoció, emite primero una nota de crédito por el mismo importe.',
            ]);
        }

        if ($documento !== null && $monto > abs($documento->saldo_centavos)) {
            throw ValidationException::withMessages(['monto' => 'El reembolso excede el saldo pendiente de la nota de crédito.']);
        }

        return $documento;
    }

    private function validarOrigen(Pago $origen, int $monto, ?Reembolso $excluir): void
    {
        if ($origen->tipo !== TipoPago::CobroCliente || $origen->direccion !== DireccionPago::Entrada || $origen->estado !== EstadoPago::Registrado) {
            throw ValidationException::withMessages(['pago' => 'Solo se reembolsan cobros a clientes registrados.']);
        }

        $previos = Reembolso::query()
            ->where('pago_origen_id', $origen->id)
            ->where('estado', '!=', EstadoReembolso::Fallido)
            ->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir->id));

        if ($origen->intento_pago_id !== null && (clone $previos)->exists()) {
            throw ValidationException::withMessages(['pago' => 'Los cobros por pasarela admiten un solo reembolso hasta verificar reembolsos parciales en sandbox.']);
        }

        if ((int) $previos->sum('monto_centavos') + $monto > $origen->monto_centavos) {
            throw ValidationException::withMessages(['monto' => 'La suma de reembolsos excede el monto del cobro.']);
        }
    }

    /**
     * El intento indicado debe ser el del cobro (el cobro por pasarela lo liga en `pagos.intento_pago_id`).
     *
     * @throws ValidationException
     */
    private function validarPasarela(Pago $origen, ?IntentoPago $intento): void
    {
        if ($intento !== null && $origen->intento_pago_id !== $intento->id) {
            throw ValidationException::withMessages(['intento_pago_id' => 'El intento de pago no corresponde al cobro que se reembolsa.']);
        }
    }

    private function documentoDeNota(NotaCredito $nota, Pago $origen): DocumentoSaldo
    {
        if (($motivo = self::motivoNotaNoCorresponde($nota, $origen)) !== null) {
            throw ValidationException::withMessages(['nota_credito_id' => $motivo]);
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

    /**
     * Pago de salida y su efecto: aplicación al documento de la nota o reducción del anticipo. Si la cuenta es el
     * efectivo de una caja, pasa por su sesión abierta.
     *
     * @throws ValidationException
     */
    private function registrarSalida(
        Pago $origen,
        ?Pedido $pedido,
        ?DocumentoSaldo $documento,
        int $monto,
        User $usuario,
        string $clave,
        ?CuentaFinanciera $cuenta,
        ?MetodoPago $metodo,
        CarbonInterface $fecha,
        ?SesionCaja $sesionCaja,
    ): Pago {
        $cuenta ??= $origen->cuenta()->firstOrFail();
        $metodo ??= $origen->metodo;
        $sesionPorRegistrar = $this->sesionDeCaja($origen, $cuenta, $monto, $sesionCaja);

        $pagoSalida = $this->pagos->ejecutar(
            TipoPago::ReembolsoCliente, DireccionPago::Salida, $cuenta, $metodo,
            $monto, $fecha, $clave,
            $documento !== null ? $documento->categoria : CategoriaFinanciera::sistema('anticipos_clientes'),
            $usuario, $pedido,
            contraparte: $origen->contraparte_type !== null ? $origen->contraparte : null,
            referencia: $origen->folio,
            porAplicar: $documento !== null,
        );

        if ($documento !== null) {
            $this->aplicar->ejecutar($pagoSalida, $documento, $monto, $fecha, $usuario);
        } else {
            $origen->forceFill(['saldo_no_aplicado_centavos' => $origen->saldo_no_aplicado_centavos - $monto])->save();
        }

        if ($sesionPorRegistrar !== null) {
            PagoSesionCaja::query()->forceCreate([
                'sesion_caja_id' => $sesionPorRegistrar['sesion']->id,
                'venta_sesion_caja_id' => $sesionPorRegistrar['venta_sesion_caja_id'],
                'pago_id' => $pagoSalida->id,
                'tipo' => TipoPagoMostrador::Reembolso,
                'metodo' => $metodo,
                'monto_centavos' => $monto,
                'referencia' => $origen->folio,
            ]);
        }

        return $pagoSalida;
    }

    /**
     * Si la cuenta es el efectivo de una caja: exige su sesión abierta y efectivo suficiente. Devuelve la sesión y la
     * venta de mostrador en la que hay que asentar el reembolso (null si no es caja o si quien llama ya lo asienta).
     *
     * @return array{sesion: SesionCaja, venta_sesion_caja_id: int}|null
     *
     * @throws ValidationException
     */
    private function sesionDeCaja(Pago $origen, CuentaFinanciera $cuenta, int $monto, ?SesionCaja $sesionCaja): ?array
    {
        $caja = Caja::query()->where('cuenta_efectivo_id', $cuenta->id)->first();

        if ($caja === null) {
            return null;
        }

        if ($sesionCaja !== null) {
            if ($sesionCaja->caja_id !== $caja->id) {
                throw ValidationException::withMessages(['cuenta_financiera_id' => "La cuenta «{$cuenta->nombre}» es de otra caja que la sesión."]);
            }

            $sesion = $sesionCaja;
            $ventaSesion = null;
        } else {
            /** @var SesionCaja|null $sesion */
            $sesion = SesionCaja::query()->where('caja_abierta_id', $caja->id)->lockForUpdate()->first();

            if ($sesion === null) {
                throw ValidationException::withMessages(['cuenta_financiera_id' => "La cuenta «{$cuenta->nombre}» es el efectivo de la caja «{$caja->nombre}» y no tiene una sesión abierta: abre la caja para entregar el efectivo o elige otra cuenta para el reembolso."]);
            }

            $ventaSesion = PagoSesionCaja::query()->where('pago_id', $origen->id)->value('venta_sesion_caja_id');

            if ($ventaSesion === null) {
                throw ValidationException::withMessages(['cuenta_financiera_id' => "El cobro no se registró en una venta de mostrador, así que su reembolso no puede salir del efectivo de la caja «{$caja->nombre}»: elige otra cuenta."]);
            }
        }

        $disponible = $this->sesiones->saldoActual($cuenta);

        if ($monto > $disponible) {
            throw ValidationException::withMessages(['monto' => "No hay efectivo suficiente en la caja «{$caja->nombre}» para reembolsar ($".Importe::aPesos($disponible).').']);
        }

        return $ventaSesion === null ? null : ['sesion' => $sesion, 'venta_sesion_caja_id' => (int) $ventaSesion];
    }

    private function cerrar(Reembolso $reembolso, Pago $origen, ?Pedido $pedido, Pago $pagoSalida, User $usuario): void
    {
        $this->auditoria->registrar(
            accion: 'reembolsar',
            modulo: 'finanzas',
            entidad: $reembolso,
            valoresNuevos: ['pago_origen' => $origen->folio, 'monto_centavos' => $reembolso->monto_centavos, 'motivo' => $reembolso->motivo->value, 'nota_credito_id' => $reembolso->nota_credito_id, 'intento_pago_id' => $reembolso->intento_pago_id, 'id_reembolso_pasarela' => $reembolso->id_reembolso_pasarela],
            descripcion: "Reembolso de {$origen->folio}",
            motivo: $reembolso->descripcion,
            usuario: $usuario,
        );

        if ($pedido !== null) {
            $this->eventos->ejecutar($pedido, 'reembolso', "Reembolso {$pagoSalida->folio} ({$reembolso->motivo->etiqueta()})", $usuario, datos: ['reembolso_id' => $reembolso->id, 'monto_centavos' => $reembolso->monto_centavos]);
            $this->estadoPago->ejecutar($pedido, $usuario);
        }
    }
}
