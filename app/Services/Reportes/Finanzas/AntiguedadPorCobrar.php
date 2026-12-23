<?php

namespace App\Services\Reportes\Finanzas;

use App\Enums\NaturalezaDocumento;

/**
 * Cobranza: cuentas por cobrar abiertas por antigüedad.
 */
class AntiguedadPorCobrar extends AntiguedadSaldos
{
    public function clave(): string
    {
        return 'cobranza-antiguedad';
    }

    public function titulo(): string
    {
        return 'Cobranza y antigüedad de saldos';
    }

    public function descripcion(): string
    {
        return 'Cuentas por cobrar abiertas por cliente y días de vencimiento.';
    }

    protected function naturaleza(): NaturalezaDocumento
    {
        return NaturalezaDocumento::PorCobrar;
    }
}
