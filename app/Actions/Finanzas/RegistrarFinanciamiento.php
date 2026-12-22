<?php

namespace App\Actions\Finanzas;

use App\Enums\DireccionPago;
use App\Enums\MetodoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Movimientos que no son ingreso ni gasto (FINANCIAL_RULES §2.3): préstamos recibidos, aportaciones y retiros de
 * capital. Los abonos a capital usan `PagarDocumento` sobre el documento del préstamo; los intereses se registran
 * con `RegistrarGasto` en una categoría de gasto financiero.
 */
class RegistrarFinanciamiento
{
    public function __construct(
        private readonly RegistrarPago $pagos,
        private readonly CrearDocumentoSaldo $documentos,
    ) {}

    /**
     * Préstamo recibido: pago de entrada `financiamiento` (saldo no aplicado 0) + documento `prestamo` cuyo origen es
     * ese pago, con saldo = principal. El principal no entra a resultados.
     *
     * @throws ValidationException
     */
    public function recibirPrestamo(
        CuentaFinanciera $cuenta,
        int $principalCentavos,
        CarbonInterface $fecha,
        string $concepto,
        string $claveIdempotencia,
        User $usuario,
        MetodoPago $metodo = MetodoPago::Transferencia,
        ?CarbonInterface $fechaVencimiento = null,
        ?string $referencia = null,
        ?CategoriaFinanciera $categoria = null,
    ): DocumentoSaldo {
        $categoria ??= CategoriaFinanciera::sistema('prestamos_bancarios');

        return DB::transaction(function () use ($cuenta, $principalCentavos, $fecha, $concepto, $claveIdempotencia, $usuario, $metodo, $fechaVencimiento, $referencia, $categoria): DocumentoSaldo {
            $pago = $this->pagos->ejecutar(
                TipoPago::Financiamiento, DireccionPago::Entrada, $cuenta, $metodo, $principalCentavos, $fecha,
                $claveIdempotencia, $categoria, $usuario, referencia: $referencia, notas: $concepto, porAplicar: false,
            );

            return $this->documentos->ejecutar(
                NaturalezaDocumento::Prestamo, $categoria, $concepto, $fecha, $principalCentavos, 0,
                origen: $pago, fechaVencimiento: $fechaVencimiento, referenciaExterna: $referencia, usuario: $usuario,
                claveIdempotencia: "prestamo:{$pago->uuid}",
            );
        });
    }

    /**
     * @throws ValidationException
     */
    public function registrarAportacion(CuentaFinanciera $cuenta, int $montoCentavos, CarbonInterface $fecha, string $claveIdempotencia, User $usuario, MetodoPago $metodo = MetodoPago::Transferencia, ?string $notas = null): Pago
    {
        return $this->pagos->ejecutar(
            TipoPago::AportacionCapital, DireccionPago::Entrada, $cuenta, $metodo, $montoCentavos, $fecha,
            $claveIdempotencia, CategoriaFinanciera::sistema('aportaciones_capital'), $usuario, notas: $notas, porAplicar: false,
        );
    }

    /**
     * @throws ValidationException
     */
    public function registrarRetiro(CuentaFinanciera $cuenta, int $montoCentavos, CarbonInterface $fecha, string $claveIdempotencia, User $usuario, MetodoPago $metodo = MetodoPago::Transferencia, ?string $notas = null): Pago
    {
        return $this->pagos->ejecutar(
            TipoPago::RetiroCapital, DireccionPago::Salida, $cuenta, $metodo, $montoCentavos, $fecha,
            $claveIdempotencia, CategoriaFinanciera::sistema('retiros_capital'), $usuario, notas: $notas, porAplicar: false,
        );
    }
}
