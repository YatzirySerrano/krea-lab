<?php

namespace App\Services\Reportes\Finanzas;

use App\Enums\NaturalezaDocumento;

/**
 * Cuentas por pagar abiertas por antigüedad.
 */
class AntiguedadPorPagar extends AntiguedadSaldos
{
    public function clave(): string
    {
        return 'cuentas-por-pagar-antiguedad';
    }

    public function titulo(): string
    {
        return 'Cuentas por pagar por antigüedad';
    }

    public function descripcion(): string
    {
        return 'Cuentas por pagar abiertas por proveedor y días de vencimiento.';
    }

    protected function naturaleza(): NaturalezaDocumento
    {
        return NaturalezaDocumento::PorPagar;
    }
}
