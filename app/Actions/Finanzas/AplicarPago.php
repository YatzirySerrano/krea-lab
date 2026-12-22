<?php

namespace App\Actions\Finanzas;

use App\Enums\DireccionPago;
use App\Enums\EstadoAplicacion;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\EstadoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Models\AplicacionPago;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aplica (parcial o totalmente) un pago a un documento de saldo sin sobreaplicar.
 *
 * Concurrencia: bloquea primero el pago y después el documento (`lockForUpdate`, siempre en ese orden para
 * evitar interbloqueos) y valida los saldos con las filas bloqueadas. Reglas (FINANCIAL_RULES §9, §13):
 * Σ aplicaciones ≤ monto del pago y ≤ |total| del documento; dirección y tipo compatibles con la naturaleza
 * del documento; un pago no se aplica a documentos de distinta sección de flujo.
 */
class AplicarPago
{
    public function __construct(private readonly AsegurarPeriodoAbierto $periodos) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Pago $pago, DocumentoSaldo $documento, int $montoCentavos, ?CarbonInterface $fecha = null, ?User $usuario = null): AplicacionPago
    {
        if ($montoCentavos <= 0) {
            throw ValidationException::withMessages(['monto' => 'El monto a aplicar debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($pago, $documento, $montoCentavos, $fecha, $usuario): AplicacionPago {
            $fecha ??= CarbonImmutable::now();
            $periodo = $this->periodos->ejecutar($fecha, 'aplicado_en');

            /** @var Pago $pago */
            $pago = Pago::query()->whereKey($pago->id)->lockForUpdate()->firstOrFail();
            /** @var DocumentoSaldo $documento */
            $documento = DocumentoSaldo::query()->with('categoria')->whereKey($documento->id)->lockForUpdate()->firstOrFail();

            $this->validarCompatibilidad($pago, $documento);

            if ($montoCentavos > $pago->saldo_no_aplicado_centavos) {
                throw ValidationException::withMessages(['monto' => 'El monto excede el saldo no aplicado del pago.']);
            }

            $pendiente = abs($documento->saldo_centavos);

            if ($montoCentavos > $pendiente) {
                throw ValidationException::withMessages(['monto' => 'El monto excede el saldo pendiente del documento.']);
            }

            $aplicacion = AplicacionPago::query()->forceCreate([
                'pago_id' => $pago->id,
                'documento_saldo_id' => $documento->id,
                'monto_centavos' => $montoCentavos,
                'aplicado_en' => $fecha,
                'periodo_financiero_id' => $periodo->id,
                'estado' => EstadoAplicacion::Activa,
                'creado_por' => $usuario?->id,
            ]);

            $pago->forceFill(['saldo_no_aplicado_centavos' => $pago->saldo_no_aplicado_centavos - $montoCentavos])->save();

            $signo = $documento->total_centavos < 0 ? -1 : 1;
            $nuevoSaldo = $documento->saldo_centavos - $signo * $montoCentavos;
            $estado = self::estadoPorSaldo($documento->total_centavos, $nuevoSaldo);
            $documento->estado->asegurarTransicionA($estado);
            $documento->forceFill(['saldo_centavos' => $nuevoSaldo, 'estado' => $estado])->save();

            return $aplicacion;
        });
    }

    public static function estadoPorSaldo(int $total, int $saldo): EstadoDocumentoSaldo
    {
        return match (true) {
            $saldo === 0 => EstadoDocumentoSaldo::Liquidado,
            $saldo === $total => EstadoDocumentoSaldo::Pendiente,
            default => EstadoDocumentoSaldo::Parcial,
        };
    }

    private function validarCompatibilidad(Pago $pago, DocumentoSaldo $documento): void
    {
        if ($pago->estado !== EstadoPago::Registrado || $pago->revierte_a_id !== null) {
            throw ValidationException::withMessages(['pago' => 'Solo se aplican pagos registrados.']);
        }

        if (in_array($documento->estado, [EstadoDocumentoSaldo::Cancelado, EstadoDocumentoSaldo::Borrador], true)) {
            throw ValidationException::withMessages(['documento' => 'El documento no admite aplicaciones.']);
        }

        $compatible = match ($documento->naturaleza) {
            NaturalezaDocumento::PorCobrar => $documento->total_centavos >= 0
                ? $pago->direccion === DireccionPago::Entrada && $pago->tipo === TipoPago::CobroCliente
                : $pago->direccion === DireccionPago::Salida && $pago->tipo === TipoPago::ReembolsoCliente,
            NaturalezaDocumento::PorPagar => $pago->direccion === DireccionPago::Salida
                && in_array($pago->tipo, [TipoPago::PagoProveedor, TipoPago::Financiamiento, TipoPago::Otro], true),
            NaturalezaDocumento::Prestamo => $pago->direccion === DireccionPago::Salida && $pago->tipo === TipoPago::Financiamiento,
        };

        if (! $compatible) {
            throw ValidationException::withMessages(['documento' => "Un pago «{$pago->tipo->etiqueta()}» no puede aplicarse a un documento {$documento->naturaleza->etiqueta()}."]);
        }

        $pago->loadMissing('categoria');

        if ($pago->categoria->seccion_flujo !== $documento->categoria->seccion_flujo) {
            throw ValidationException::withMessages(['documento' => 'Un pago no puede aplicarse a documentos de distinta sección de flujo.']);
        }
    }
}
