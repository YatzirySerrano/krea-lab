<?php

namespace App\Enums;

/**
 * Clasificación de los documentos del expediente del empleado.
 */
enum TipoDocumentoEmpleado: string
{
    case Identificacion = 'identificacion';
    case ComprobanteDomicilio = 'comprobante_domicilio';
    case ActaNacimiento = 'acta_nacimiento';
    case Curp = 'curp';
    case ConstanciaFiscal = 'constancia_fiscal';
    case Imss = 'imss';
    case ComprobanteEstudios = 'comprobante_estudios';
    case Certificacion = 'certificacion';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Identificacion => 'Identificación oficial',
            self::ComprobanteDomicilio => 'Comprobante de domicilio',
            self::ActaNacimiento => 'Acta de nacimiento',
            self::Curp => 'Constancia de CURP',
            self::ConstanciaFiscal => 'Constancia de situación fiscal',
            self::Imss => 'Documento del IMSS',
            self::ComprobanteEstudios => 'Comprobante de estudios',
            self::Certificacion => 'Certificación o curso',
            self::Otro => 'Otro',
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
