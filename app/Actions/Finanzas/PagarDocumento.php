<?php

namespace App\Actions\Finanzas;

use App\Enums\DireccionPago;
use App\Enums\MetodoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Enums\TipoResultado;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Paga (total o parcialmente) un documento por pagar o un préstamo: pago de salida + aplicación + movimiento en
 * una transacción. El pago toma la categoría del documento (§9: la categoría del movimiento es la del documento).
 * Intereses (gasto financiero) y abonos a capital se pagan con tipo `financiamiento` (§2.3).
 */
class PagarDocumento
{
    public function __construct(
        private readonly RegistrarPago $pagos,
        private readonly AplicarPago $aplicar,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(
        DocumentoSaldo $documento,
        CuentaFinanciera $cuenta,
        MetodoPago $metodo,
        int $montoCentavos,
        CarbonInterface $fecha,
        string $claveIdempotencia,
        ?User $usuario = null,
        ?string $referencia = null,
    ): Pago {
        if ($documento->naturaleza === NaturalezaDocumento::PorCobrar) {
            throw ValidationException::withMessages(['documento' => 'Los documentos por cobrar se liquidan con cobros a clientes.']);
        }

        $documento->loadMissing('categoria');
        $tipo = $documento->naturaleza === NaturalezaDocumento::Prestamo
            || $documento->categoria->tipo_resultado === TipoResultado::GastoFinanciero
                ? TipoPago::Financiamiento
                : TipoPago::PagoProveedor;

        return DB::transaction(function () use ($documento, $cuenta, $metodo, $montoCentavos, $fecha, $claveIdempotencia, $usuario, $referencia, $tipo): Pago {
            $pago = $this->pagos->ejecutar(
                $tipo, DireccionPago::Salida, $cuenta, $metodo, $montoCentavos, $fecha, $claveIdempotencia,
                $documento->categoria, $usuario,
                contraparte: $documento->contraparte_type !== null ? $documento->contraparte : null,
                referencia: $referencia ?? $documento->folio,
                porAplicar: true,
            );

            if ($pago->wasRecentlyCreated) {
                $this->aplicar->ejecutar($pago, $documento, $montoCentavos, $fecha, $usuario);
            }

            return $pago->refresh();
        });
    }
}
