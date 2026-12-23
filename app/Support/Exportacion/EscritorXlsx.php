<?php

namespace App\Support\Exportacion;

use App\Services\Reportes\Columna;
use RuntimeException;
use ZipArchive;

/**
 * XLSX mínimo (Office Open XML / SpreadsheetML) escrito con `ZipArchive`, sin dependencias.
 *
 * - Hoja «Reporte»: encabezados en negritas y fijos, una fila por registro y fila «Total».
 *   Números como celdas numéricas: pesos con formato `#,##0.00` (derivados de centavos con BCMath), cantidades
 *   `#,##0.####`, enteros `#,##0` y porcentajes `0.00`. Texto y fechas como cadenas en línea (`inlineStr`).
 * - Hoja «Metadatos»: reporte, filtros, fecha de generación (zona comercial), usuario y leyenda.
 *
 * La hoja de datos se escribe a un archivo temporal fila por fila y se agrega al zip al cerrar.
 */
class EscritorXlsx implements EscritorTabla
{
    /** Índices de estilo en `xl/styles.xml` (cellXfs). */
    private const array ESTILOS = [
        'texto' => 0, 'encabezado' => 1, 'pesos' => 2, 'cantidad' => 3, 'porcentaje' => 4, 'entero' => 5,
        'total_texto' => 6, 'total_pesos' => 7, 'total_cantidad' => 8, 'total_porcentaje' => 9, 'total_entero' => 10,
    ];

    private ?string $ruta = null;

    private ?string $rutaHoja = null;

    /** @var resource|null */
    private $hoja = null;

    private int $numeroFila = 0;

    /** @var list<Columna> */
    private array $columnas = [];

    public function extension(): string
    {
        return 'xlsx';
    }

    public function tipoMime(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    public function abrir(string $ruta): void
    {
        $this->ruta = $ruta;
        $this->rutaHoja = $ruta.'.hoja.xml';
        $hoja = fopen($this->rutaHoja, 'wb');

        if ($hoja === false) {
            throw new RuntimeException('No se pudo crear el archivo de exportación.');
        }

        $this->hoja = $hoja;
        $this->numeroFila = 0;
    }

    public function encabezados(array $columnas): void
    {
        $this->columnas = $columnas;
        $anchos = '';

        foreach ($columnas as $indice => $columna) {
            $numero = $indice + 1;
            $ancho = $columna->ancho ?? max(12, min(40, mb_strlen($columna->titulo) + 4));
            $anchos .= '<col min="'.$numero.'" max="'.$numero.'" width="'.$ancho.'" customWidth="1"/>';
        }

        $this->escribir('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .($anchos === '' ? '' : "<cols>{$anchos}</cols>")
            .'<sheetData>');

        $this->escribirFila(array_map(fn (Columna $c): string => self::celdaTexto($c->titulo, self::ESTILOS['encabezado']), $columnas));
    }

    public function fila(array $columnas, array $fila, bool $esTotal = false): void
    {
        $celdas = [];

        foreach ($columnas as $indice => $columna) {
            $valor = $fila[$columna->clave] ?? null;

            if ($esTotal && $indice === 0 && ! $columna->esNumerica()) {
                $celdas[] = self::celdaTexto('Total', self::ESTILOS['total_texto']);

                continue;
            }

            if ($columna->esNumerica()) {
                $numero = ValorExportado::numero($columna, $valor);
                $estilo = self::ESTILOS[($esTotal ? 'total_' : '').self::estiloNumerico($columna)];
                $celdas[] = $numero === null ? '<c s="'.$estilo.'"/>' : '<c s="'.$estilo.'"><v>'.$numero.'</v></c>';

                continue;
            }

            $celdas[] = self::celdaTexto(is_scalar($valor) ? (string) $valor : '', self::ESTILOS[$esTotal ? 'total_texto' : 'texto']);
        }

        $this->escribirFila($celdas);
    }

    public function cerrar(array $metadatos): void
    {
        if ($this->ruta === null || $this->rutaHoja === null) {
            throw new RuntimeException('El archivo de exportación no está abierto.');
        }

        $ultimaColumna = self::letraColumna(max(1, count($this->columnas)));
        $filtro = $this->numeroFila > 1 ? '<autoFilter ref="A1:'.$ultimaColumna.$this->numeroFila.'"/>' : '';
        $this->escribir('</sheetData>'.$filtro.'<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="1" orientation="landscape"/></worksheet>');

        if (is_resource($this->hoja)) {
            fclose($this->hoja);
        }

        $this->hoja = null;

        $zip = new ZipArchive;

        if ($zip->open($this->ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo de exportación.');
        }

        $zip->addFromString('[Content_Types].xml', self::tiposContenido());
        $zip->addFromString('_rels/.rels', self::relacionesRaiz());
        $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>KREA LAB</Application></Properties>');
        $zip->addFromString('xl/workbook.xml', self::libro());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::relacionesLibro());
        $zip->addFromString('xl/styles.xml', self::estilos());
        $zip->addFile($this->rutaHoja, 'xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet2.xml', self::hojaMetadatos($metadatos));
        $zip->close();

        @unlink($this->rutaHoja);
    }

    /**
     * Letra de columna de Excel para un número 1-based (1 → A, 27 → AA).
     */
    public static function letraColumna(int $numero): string
    {
        $letras = '';

        while ($numero > 0) {
            $resto = ($numero - 1) % 26;
            $letras = chr(65 + $resto).$letras;
            $numero = intdiv($numero - 1, 26);
        }

        return $letras;
    }

    /**
     * Escapa texto para XML 1.0 quitando los caracteres de control no permitidos.
     */
    public static function xml(string $texto): string
    {
        $limpio = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $texto) ?? '';

        return htmlspecialchars($limpio, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  list<string>  $celdas
     */
    private function escribirFila(array $celdas): void
    {
        $this->numeroFila++;
        $xml = '<row r="'.$this->numeroFila.'">';

        foreach ($celdas as $indice => $celda) {
            $xml .= preg_replace('/^<c /', '<c r="'.self::letraColumna($indice + 1).$this->numeroFila.'" ', $celda, 1);
        }

        $this->escribir($xml.'</row>');
    }

    private function escribir(string $xml): void
    {
        if (! is_resource($this->hoja)) {
            throw new RuntimeException('El archivo de exportación no está abierto.');
        }

        fwrite($this->hoja, $xml);
    }

    private static function celdaTexto(string $texto, int $estilo): string
    {
        return '<c s="'.$estilo.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml($texto).'</t></is></c>';
    }

    private static function estiloNumerico(Columna $columna): string
    {
        return match ($columna->tipo) {
            Columna::CENTAVOS => 'pesos',
            Columna::CANTIDAD => 'cantidad',
            Columna::PORCENTAJE => 'porcentaje',
            default => 'entero',
        };
    }

    /**
     * @param  list<array{0: string, 1: string}>  $metadatos
     */
    private static function hojaMetadatos(array $metadatos): string
    {
        $filas = '';

        foreach ($metadatos as $indice => [$etiqueta, $valor]) {
            $numero = $indice + 1;
            $filas .= '<row r="'.$numero.'">'
                .'<c r="A'.$numero.'" s="1" t="inlineStr"><is><t xml:space="preserve">'.self::xml($etiqueta).'</t></is></c>'
                .'<c r="B'.$numero.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml($valor).'</t></is></c></row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols><col min="1" max="1" width="26" customWidth="1"/><col min="2" max="2" width="80" customWidth="1"/></cols>'
            ."<sheetData>{$filas}</sheetData></worksheet>";
    }

    private static function tiposContenido(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private static function relacionesRaiz(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    private static function libro(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/><sheet name="Metadatos" sheetId="2" r:id="rId2"/></sheets>'
            .'</workbook>';
    }

    private static function relacionesLibro(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    /**
     * Estilos: 0 texto, 1 encabezado, 2 pesos, 3 cantidad, 4 porcentaje, 5 entero; 6–10 los mismos en negritas (totales).
     */
    private static function estilos(): string
    {
        $formatos = [0, 0, 4, 164, 2, 3];
        $xfs = '';

        foreach ([0, 1] as $fuente) {
            foreach ($formatos as $indice => $formato) {
                if ($fuente === 1 && $indice === 1) {
                    continue;
                }

                $negrita = $fuente === 1 || $indice === 1 ? 1 : 0;
                $xfs .= '<xf numFmtId="'.$formato.'" fontId="'.$negrita.'" fillId="0" borderId="0" xfId="0"'
                    .($formato === 0 ? '' : ' applyNumberFormat="1"').($negrita === 1 ? ' applyFont="1"' : '').'/>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.####"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="11">'.$xfs.'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
