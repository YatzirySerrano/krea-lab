<?php

namespace App\Models\Concerns;

use App\Services\Auditoria\RegistradorAuditoria;

/**
 * Complemento de `Auditable` para datos personales y salariales: la bitácora registra QUÉ campo cambió,
 * pero su valor se guarda como `[OCULTO]`. Así ni el visor de auditoría ni una exportación de
 * `registros_auditoria` exponen CURP, RFC, NSS, domicilio, contacto de emergencia o sueldos,
 * aunque quien consulte la bitácora no tenga permisos de personal.
 *
 * El modelo define `camposConValorOculto()`; el valor real solo vive en su tabla (cifrado si aplica).
 */
trait OcultaValoresEnAuditoria
{
    /**
     * @return list<string>
     */
    abstract protected function camposConValorOculto(): array;

    /**
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>
     */
    protected function atributosAuditables(array $atributos): array
    {
        $ocultos = $this->camposConValorOculto();
        $excluir = [
            ...array_diff($this->getHidden(), $ocultos),
            ...$this->camposExcluidosDeAuditoria(),
            'created_at',
            'updated_at',
        ];

        $auditables = array_diff_key($atributos, array_flip($excluir));

        foreach ($ocultos as $campo) {
            if (array_key_exists($campo, $auditables)) {
                $auditables[$campo] = $auditables[$campo] === null ? null : RegistradorAuditoria::VALOR_OCULTO;
            }
        }

        return $auditables;
    }
}
