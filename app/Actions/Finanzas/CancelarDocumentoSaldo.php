<?php

namespace App\Actions\Finanzas;

use App\Enums\EstadoAplicacion;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\NaturalezaDocumento;
use App\Models\AplicacionPago;
use App\Models\DocumentoSaldo;
use App\Models\RecepcionCompra;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancela un documento por pagar sin aplicaciones con **asiento de reversa**: crea un documento espejo con
 * importes de signo contrario (`revierte_a_id`, saldo 0) fechado hoy en el periodo abierto; el original pasa a
 * `cancelado` con saldo 0. Los indicadores suman ambos, de modo que el periodo original conserva su cifra y la
 * corrección cae en el periodo actual.
 *
 * Los documentos por cobrar de ventas no se cancelan: se corrigen con notas de crédito (§5.2). Tampoco la CxP de una
 * recepción de compra (`esDeRecepcionCompra`).
 */
class CancelarDocumentoSaldo
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * La CxP de una recepción de compra nace junto con la entrada de inventario (FINANCIAL_RULES §2.2): cancelarla
     * sola dejaría el inventario como activo sin pasivo. Se corrige con una devolución al proveedor.
     */
    public static function esDeRecepcionCompra(DocumentoSaldo $documento): bool
    {
        return $documento->origen_type === (new RecepcionCompra)->getMorphClass();
    }

    /**
     * @throws ValidationException
     */
    public function ejecutar(DocumentoSaldo $documento, string $motivo, User $usuario, bool $permitirPrestamo = false): DocumentoSaldo
    {
        return DB::transaction(function () use ($documento, $motivo, $usuario, $permitirPrestamo): DocumentoSaldo {
            $ahora = CarbonImmutable::now();
            $periodo = $this->periodos->ejecutar($ahora);

            /** @var DocumentoSaldo $documento */
            $documento = DocumentoSaldo::query()->whereKey($documento->id)->lockForUpdate()->firstOrFail();

            $admitido = $documento->naturaleza === NaturalezaDocumento::PorPagar
                || ($permitirPrestamo && $documento->naturaleza === NaturalezaDocumento::Prestamo);

            if (! $admitido || $documento->revierte_a_id !== null) {
                throw ValidationException::withMessages(['estado' => 'Este documento no se cancela directamente.']);
            }

            if (self::esDeRecepcionCompra($documento)) {
                throw ValidationException::withMessages(['estado' => 'La cuenta por pagar de una recepción de compra no se cancela: el inventario recibido seguiría registrado. Corrígela con una devolución al proveedor.']);
            }

            if ($documento->estado === EstadoDocumentoSaldo::Cancelado) {
                throw ValidationException::withMessages(['estado' => 'El documento ya está cancelado.']);
            }

            if (AplicacionPago::query()->where('documento_saldo_id', $documento->id)->where('estado', EstadoAplicacion::Activa)->exists()) {
                throw ValidationException::withMessages(['estado' => 'El documento tiene pagos aplicados; cancela primero esos pagos.']);
            }

            $documento->estado->asegurarTransicionA(EstadoDocumentoSaldo::Cancelado);

            $reversa = DocumentoSaldo::query()->forceCreate([
                'folio' => $documento->folio.'-R',
                'naturaleza' => $documento->naturaleza,
                'origen_type' => $documento->getMorphClass(),
                'origen_id' => $documento->id,
                'contraparte_type' => $documento->contraparte_type,
                'contraparte_id' => $documento->contraparte_id,
                'categoria_financiera_id' => $documento->categoria_financiera_id,
                'periodo_financiero_id' => $periodo->id,
                'concepto' => mb_substr("Reversa de {$documento->folio}: {$motivo}", 0, 250),
                'fecha_documento' => $ahora,
                'subtotal_centavos' => -$documento->subtotal_centavos,
                'impuesto_centavos' => -$documento->impuesto_centavos,
                'total_centavos' => -$documento->total_centavos,
                'saldo_centavos' => 0,
                'estado' => EstadoDocumentoSaldo::Cancelado,
                'revierte_a_id' => $documento->id,
                'creado_por' => $usuario->id,
            ]);

            $documento->forceFill([
                'estado' => EstadoDocumentoSaldo::Cancelado,
                'saldo_centavos' => 0,
                'motivo_cancelacion' => $motivo,
                'cancelado_por' => $usuario->id,
                'cancelado_en' => $ahora,
            ])->save();

            $this->auditoria->registrar(
                accion: 'cancelar_documento',
                modulo: 'finanzas',
                entidad: $documento,
                valoresNuevos: ['estado' => EstadoDocumentoSaldo::Cancelado->value, 'reversa' => $reversa->folio],
                descripcion: "Cancelación del documento {$documento->folio}",
                motivo: $motivo,
                usuario: $usuario,
            );

            return $documento;
        });
    }
}
