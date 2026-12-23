<?php

namespace App\Policies;

use App\Actions\Finanzas\CancelarDocumentoSaldo;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\NaturalezaDocumento;
use App\Models\DocumentoSaldo;
use App\Models\User;

class DocumentoSaldoPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finanzas.pagos.consultar');
    }

    public function view(User $actor, DocumentoSaldo $documento): bool
    {
        return $actor->can('finanzas.pagos.consultar');
    }

    public function pagar(User $actor, DocumentoSaldo $documento): bool
    {
        $abierto = in_array($documento->estado, [EstadoDocumentoSaldo::Pendiente, EstadoDocumentoSaldo::Parcial], true);

        return $abierto && $documento->naturaleza !== NaturalezaDocumento::PorCobrar && $actor->can('finanzas.pagos.registrar');
    }

    public function cobrar(User $actor, DocumentoSaldo $documento): bool
    {
        $abierto = in_array($documento->estado, [EstadoDocumentoSaldo::Pendiente, EstadoDocumentoSaldo::Parcial], true);

        return $abierto && $documento->naturaleza === NaturalezaDocumento::PorCobrar && $documento->total_centavos > 0 && $actor->can('finanzas.pagos.registrar');
    }

    public function cancelar(User $actor, DocumentoSaldo $documento): bool
    {
        return $documento->naturaleza === NaturalezaDocumento::PorPagar
            && $documento->revierte_a_id === null
            && $documento->estado !== EstadoDocumentoSaldo::Cancelado
            && ! CancelarDocumentoSaldo::esDeRecepcionCompra($documento)
            && $actor->can('finanzas.gastos.cancelar');
    }
}
