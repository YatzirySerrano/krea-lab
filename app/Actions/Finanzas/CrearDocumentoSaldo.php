<?php

namespace App\Actions\Finanzas;

use App\Enums\EstadoDocumentoSaldo;
use App\Enums\NaturalezaDocumento;
use App\Models\CategoriaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\User;
use App\Services\Folios\GeneradorFolios;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea un documento de saldo (CxC, CxP o préstamo) con saldo = total. Los importes ya vienen calculados; aquí se
 * valida que total = subtotal + impuesto y que el periodo de `fecha_documento` esté abierto.
 * Un total negativo solo se admite en documentos por cobrar de notas de crédito (§5.2).
 */
class CrearDocumentoSaldo
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly GeneradorFolios $folios,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(
        NaturalezaDocumento $naturaleza,
        CategoriaFinanciera $categoria,
        string $concepto,
        CarbonInterface $fecha,
        int $subtotalCentavos,
        int $impuestoCentavos,
        ?Model $origen = null,
        ?Model $contraparte = null,
        ?CarbonInterface $fechaVencimiento = null,
        ?string $referenciaExterna = null,
        ?User $usuario = null,
        ?string $claveIdempotencia = null,
    ): DocumentoSaldo {
        if ($claveIdempotencia !== null) {
            $existente = DocumentoSaldo::query()->where('clave_idempotencia', $claveIdempotencia)->first();

            if ($existente !== null) {
                return $existente;
            }
        }

        $total = $subtotalCentavos + $impuestoCentavos;

        if ($total < 0 && $naturaleza !== NaturalezaDocumento::PorCobrar) {
            throw ValidationException::withMessages(['total' => 'Solo las notas de crédito generan documentos negativos.']);
        }

        return DB::transaction(function () use ($naturaleza, $categoria, $concepto, $fecha, $subtotalCentavos, $impuestoCentavos, $total, $origen, $contraparte, $fechaVencimiento, $referenciaExterna, $usuario, $claveIdempotencia): DocumentoSaldo {
            $periodo = $this->periodos->ejecutar($fecha, 'fecha_documento');

            return DocumentoSaldo::query()->forceCreate([
                'folio' => $this->folios->siguiente('documento_saldo'),
                'naturaleza' => $naturaleza,
                'origen_type' => $origen?->getMorphClass(),
                'origen_id' => $origen?->getKey(),
                'contraparte_type' => $contraparte?->getMorphClass(),
                'contraparte_id' => $contraparte?->getKey(),
                'categoria_financiera_id' => $categoria->id,
                'periodo_financiero_id' => $periodo->id,
                'concepto' => mb_substr($concepto, 0, 250),
                'referencia_externa' => $referenciaExterna,
                'fecha_documento' => $fecha,
                'fecha_vencimiento' => $fechaVencimiento?->toDateString(),
                'subtotal_centavos' => $subtotalCentavos,
                'impuesto_centavos' => $impuestoCentavos,
                'total_centavos' => $total,
                'saldo_centavos' => $total,
                'estado' => $total === 0 ? EstadoDocumentoSaldo::Liquidado : EstadoDocumentoSaldo::Pendiente,
                'clave_idempotencia' => $claveIdempotencia,
                'creado_por' => $usuario?->id,
            ]);
        });
    }
}
