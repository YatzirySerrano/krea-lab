<?php

namespace App\Actions\Finanzas;

use App\Enums\NaturalezaDocumento;
use App\Models\CategoriaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\LineaRecepcionCompra;
use App\Models\RecepcionCompra;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Cuenta por pagar de una recepción de compra (FINANCIAL_RULES §2.2, escenario E12): documento por pagar por lo
 * **recibido**, categoría de inventario, base = Σ round(cantidad × costo unitario) e impuesto por línea con la tasa
 * copiada en la orden. Idempotente por recepción.
 *
 * Contrato para el módulo de compras: `RegistrarRecepcionCompra` debe invocarla dentro de su transacción para que
 * inventario y CxP nazcan juntos (pendiente de integrar por el dueño de ese archivo).
 */
class RegistrarDocumentoCompra
{
    public function __construct(private readonly CrearDocumentoSaldo $documentos) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(RecepcionCompra $recepcion, ?User $usuario = null, ?CategoriaFinanciera $categoria = null): DocumentoSaldo
    {
        $recepcion->loadMissing(['lineas.lineaOrden', 'ordenCompra.proveedor']);
        $subtotal = 0;
        $impuesto = 0;

        /** @var LineaRecepcionCompra $linea */
        foreach ($recepcion->lineas as $linea) {
            $base = Decimal::importeCentavos(Decimal::normalizar($linea->cantidad), Decimal::normalizar($linea->costo_unitario, Decimal::ESCALA_COSTO));
            $subtotal += $base;
            $impuesto += Decimal::redondearEntero(Decimal::multiplicar((string) $base, Decimal::normalizar($linea->lineaOrden->tasa_impuesto, Decimal::ESCALA_COSTO)));
        }

        $fecha = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $recepcion->fecha->toDateString().' 12:00:00', Formato::zonaHoraria())->utc();

        return $this->documentos->ejecutar(
            NaturalezaDocumento::PorPagar,
            $categoria ?? CategoriaFinanciera::sistema('inventario_materiales'),
            "Recepción {$recepcion->folio} de la orden {$recepcion->ordenCompra->folio}",
            $fecha, $subtotal, $impuesto,
            origen: $recepcion, contraparte: $recepcion->ordenCompra->proveedor,
            referenciaExterna: $recepcion->folio, usuario: $usuario,
            claveIdempotencia: "recepcion_compra:{$recepcion->id}",
        );
    }
}
