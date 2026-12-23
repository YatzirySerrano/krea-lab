<?php

namespace App\Enums;

/**
 * Clasificación de un dato en la bitácora de auditoría (ver `ClasificadorDatosAuditoria` y docs/SECURITY.md).
 *
 * - Secreto, DatoPersonal y Sueldo: el valor nunca se guarda; la bitácora solo registra que el campo cambió.
 * - Costo y PrecioCompra: el valor se guarda, pero solo se muestra a quien tiene el permiso correspondiente.
 * - Publico: declarado expresamente como no sensible aunque su nombre lo parezca (p. ej. el costo de envío
 *   cobrado al cliente).
 */
enum CategoriaDatoAuditoria: string
{
    case Secreto = 'secreto';
    case DatoPersonal = 'dato_personal';
    case Sueldo = 'sueldo';
    case Costo = 'costo';
    case PrecioCompra = 'precio_compra';
    case Publico = 'publico';

    /**
     * El valor se reemplaza por `[OCULTO]` antes de persistirse.
     */
    public function seOcultaAlGuardar(): bool
    {
        return in_array($this, [self::Secreto, self::DatoPersonal, self::Sueldo], true);
    }

    /**
     * El valor se guarda y su visualización depende de permisos.
     */
    public function requierePermisoParaVer(): bool
    {
        return in_array($this, [self::Costo, self::PrecioCompra], true);
    }
}
