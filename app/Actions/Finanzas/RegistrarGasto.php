<?php

namespace App\Actions\Finanzas;

use App\Enums\MetodoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoResultado;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un gasto, compra o activo devengado como documento por pagar (§2.2). Si se paga de contado, en la
 * misma transacción se crea el pago, la aplicación y el movimiento. El pago no es gasto: el gasto es el documento.
 * Comisiones de pasarela, envíos absorbidos, intereses (gasto financiero) y maquinaria (activo fijo) usan esta Action.
 */
class RegistrarGasto
{
    public function __construct(
        private readonly CrearDocumentoSaldo $documentos,
        private readonly PagarDocumento $pagar,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  array{cuenta: CuentaFinanciera, metodo: MetodoPago, clave_idempotencia: string}|null  $pagoContado
     *
     * @throws ValidationException
     */
    public function ejecutar(
        CategoriaFinanciera $categoria,
        string $concepto,
        CarbonInterface $fecha,
        int $subtotalCentavos,
        int $impuestoCentavos,
        ?User $usuario = null,
        ?Model $contraparte = null,
        ?CarbonInterface $fechaVencimiento = null,
        ?string $referenciaExterna = null,
        ?array $pagoContado = null,
        ?Model $origen = null,
        ?string $claveIdempotencia = null,
    ): DocumentoSaldo {
        if ($claveIdempotencia !== null && ($existente = DocumentoSaldo::query()->where('clave_idempotencia', $claveIdempotencia)->first()) !== null) {
            return $existente;
        }

        if (! $categoria->activa || ! in_array($categoria->tipo_resultado, TipoResultado::registrablesComoGasto(), true)) {
            throw ValidationException::withMessages(['categoria_financiera_id' => 'La categoría no admite gastos o compras.']);
        }

        if ($subtotalCentavos <= 0 || $impuestoCentavos < 0) {
            throw ValidationException::withMessages(['subtotal' => 'El importe del gasto debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($categoria, $concepto, $fecha, $subtotalCentavos, $impuestoCentavos, $usuario, $contraparte, $fechaVencimiento, $referenciaExterna, $pagoContado, $origen, $claveIdempotencia): DocumentoSaldo {
            $documento = $this->documentos->ejecutar(
                NaturalezaDocumento::PorPagar, $categoria, $concepto, $fecha, $subtotalCentavos, $impuestoCentavos,
                origen: $origen, contraparte: $contraparte, fechaVencimiento: $fechaVencimiento,
                referenciaExterna: $referenciaExterna, usuario: $usuario, claveIdempotencia: $claveIdempotencia,
            );

            $this->auditoria->registrar(
                accion: 'registrar_gasto',
                modulo: 'finanzas',
                entidad: $documento,
                valoresNuevos: ['folio' => $documento->folio, 'categoria' => $categoria->clave, 'total_centavos' => $documento->total_centavos],
                descripcion: "Documento por pagar {$documento->folio}",
                usuario: $usuario,
            );

            if ($pagoContado !== null) {
                $this->pagar->ejecutar(
                    $documento, $pagoContado['cuenta'], $pagoContado['metodo'], $documento->total_centavos,
                    $fecha, $pagoContado['clave_idempotencia'], $usuario,
                );
            }

            return $documento->refresh();
        });
    }
}
