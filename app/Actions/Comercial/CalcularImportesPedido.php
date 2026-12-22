<?php

namespace App\Actions\Comercial;

use App\Actions\Catalogo\ValidarPersonalizacion;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Models\Impuesto;
use App\Models\VarianteProducto;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

/**
 * Cálculo de importes comerciales en el servidor (FINANCIAL_RULES §5.1 y §7). Reutilizable por pedidos, carrito,
 * punto de venta y cotizaciones: nunca se confía en importes enviados por el cliente.
 *
 * Por línea, con BCMath y un solo redondeo half-up a centavo por importe:
 * - `precio_lista_centavos` es el precio que ve el cliente (con o sin impuesto según `precio_incluye_impuestos`),
 *   más el cargo por personalización validado con `ValidarPersonalizacion`.
 * - Descuentos (por línea y la parte prorrateada del global) se expresan en los mismos términos que el precio de
 *   lista. El global se prorratea proporcional al importe neto de cada línea con **residuo mayor**: Σ = exacto.
 * - Con impuesto incluido: `total = importe − descuentos`; `subtotal = round(total / (1 + tasa))`;
 *   `impuesto = total − subtotal` (el total mostrado se respeta al centavo).
 * - Sin impuesto incluido: `subtotal = importe − descuentos`; `impuesto = round(subtotal × tasa)`.
 * - `importe_bruto_centavos` = base sin impuesto antes de descuentos; `descuento_centavos` = bruto − subtotal.
 * - Totales del documento = Σ líneas; el impuesto nunca se recalcula sobre el total.
 *
 * @phpstan-type LineaEntrada array{variante?: VarianteProducto|null, cantidad: string|int, descuento_centavos?: int, personalizacion?: array<int|string, mixed>|null, concepto?: ConceptoLinea, descripcion?: string|null, sku?: string|null, precio_lista_centavos?: int, precio_incluye_impuestos?: bool, impuesto?: Impuesto|null}
 * @phpstan-type LineaCalculada array{variante_producto_id: int|null, concepto: ConceptoLinea, descripcion: string, sku: string|null, cantidad: string, precio_lista_centavos: int, precio_incluye_impuestos: bool, precio_unitario_centavos: int, impuesto_id: int|null, tasa_impuesto: string, descuento_linea_centavos: int, descuento_prorrateado_centavos: int, importe_bruto_centavos: int, descuento_centavos: int, subtotal_centavos: int, impuesto_centavos: int, total_centavos: int, costo_unitario_estimado_centavos: int|null, cargo_personalizacion_centavos: int, personalizacion: array<string, mixed>|null, orden: int}
 * @phpstan-type ResultadoImportes array{lineas: list<LineaCalculada>, importe_bruto_centavos: int, descuento_global_centavos: int, descuento_centavos: int, subtotal_centavos: int, impuesto_centavos: int, total_centavos: int}
 */
class CalcularImportesPedido
{
    public function __construct(private readonly ValidarPersonalizacion $personalizacion) {}

    /**
     * @param  list<LineaEntrada>  $lineas
     * @return ResultadoImportes
     *
     * @throws ValidationException
     */
    public function ejecutar(array $lineas, int $descuentoGlobalCentavos = 0): array
    {
        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Agrega al menos una línea.']);
        }

        if ($descuentoGlobalCentavos < 0) {
            throw ValidationException::withMessages(['descuento_global' => 'El descuento no puede ser negativo.']);
        }

        $preparadas = [];

        foreach ($lineas as $indice => $linea) {
            $preparadas[] = $this->preparar($linea, $indice);
        }

        $netos = array_map(fn (array $p): int => $p['importe_lista'] - $p['descuento_linea_centavos'], $preparadas);
        $prorrateo = self::prorratearResiduoMayor($descuentoGlobalCentavos, $netos, 'descuento_global');

        $resultado = [];

        foreach ($preparadas as $indice => $p) {
            $resultado[] = $this->importes($p, $prorrateo[$indice], $indice);
        }

        return [
            'lineas' => $resultado,
            'importe_bruto_centavos' => array_sum(array_column($resultado, 'importe_bruto_centavos')),
            'descuento_global_centavos' => $descuentoGlobalCentavos,
            'descuento_centavos' => array_sum(array_column($resultado, 'descuento_centavos')),
            'subtotal_centavos' => array_sum(array_column($resultado, 'subtotal_centavos')),
            'impuesto_centavos' => array_sum(array_column($resultado, 'impuesto_centavos')),
            'total_centavos' => array_sum(array_column($resultado, 'total_centavos')),
        ];
    }

    /**
     * Reparte `$monto` proporcional a `$pesos` con el método de residuo mayor: Σ partes = monto exacto.
     * Empates en el residuo se resuelven a favor de la línea anterior. Aritmética entera con BCMath.
     *
     * @param  list<int>  $pesos
     * @return list<int>
     *
     * @throws ValidationException
     */
    public static function prorratearResiduoMayor(int $monto, array $pesos, string $campo = 'monto'): array
    {
        $total = array_sum($pesos);

        if ($monto === 0) {
            return array_fill(0, count($pesos), 0);
        }

        if ($monto > $total) {
            throw ValidationException::withMessages([$campo => 'El descuento excede el importe a descontar.']);
        }

        $partes = [];
        $residuos = [];

        foreach ($pesos as $indice => $peso) {
            $producto = bcmul((string) $monto, (string) $peso, 0);
            $partes[$indice] = (int) bcdiv($producto, (string) $total, 0);
            $residuos[$indice] = (int) bcmod($producto, (string) $total, 0);
        }

        $faltante = $monto - array_sum($partes);
        $orden = array_keys($residuos);
        usort($orden, fn (int $a, int $b): int => $residuos[$b] <=> $residuos[$a] ?: $a <=> $b);

        foreach (array_slice($orden, 0, $faltante) as $indice) {
            $partes[$indice]++;
        }

        return array_values($partes);
    }

    /**
     * Base sin impuesto de un importe con impuesto incluido: round_half_up(importe / (1 + tasa)).
     */
    public static function baseDesdeTotal(int $totalCentavos, string $tasa): int
    {
        $divisor = Decimal::sumar('1', $tasa, Decimal::ESCALA_COSTO);

        return Decimal::redondearEntero(Decimal::dividir((string) $totalCentavos, $divisor));
    }

    public static function impuestoSobreBase(int $baseCentavos, string $tasa): int
    {
        return Decimal::redondearEntero(Decimal::multiplicar((string) $baseCentavos, $tasa));
    }

    /**
     * @param  LineaEntrada  $linea
     * @return array<string, mixed>
     */
    private function preparar(array $linea, int $indice): array
    {
        $campo = "lineas.{$indice}";
        $cantidad = Decimal::normalizar((string) $linea['cantidad']);

        if (! Decimal::esPositivo($cantidad)) {
            throw ValidationException::withMessages(["{$campo}.cantidad" => 'La cantidad debe ser mayor que cero.']);
        }

        $variante = $linea['variante'] ?? null;
        $cargoPersonalizacion = 0;
        $personalizacion = null;

        if ($variante !== null) {
            $variante->loadMissing('producto.impuesto');
            $producto = $variante->producto;

            if (! $variante->activo || $producto->estado === EstadoProducto::Archivado) {
                throw ValidationException::withMessages(["{$campo}.variante_producto_id" => "La variante {$variante->sku} no está disponible para venta."]);
            }

            $respuestas = $linea['personalizacion'] ?? [];

            if ($respuestas !== [] || $producto->opcionesPersonalizacion()->where('activo', true)->exists()) {
                try {
                    $validada = $this->personalizacion->ejecutar($producto, $respuestas);
                } catch (ValidationException $excepcion) {
                    throw ValidationException::withMessages(
                        collect($excepcion->errors())->mapWithKeys(fn (array $mensajes, string $clave): array => ["{$campo}.{$clave}" => $mensajes])->all(),
                    );
                }

                $cargoPersonalizacion = $validada['costo_adicional_centavos'];
                $personalizacion = $validada;
            }

            $impuesto = $producto->impuesto;
            $datos = [
                'variante_producto_id' => $variante->id,
                'concepto' => $producto->tipo === TipoProducto::Servicio ? ConceptoLinea::Servicio : ConceptoLinea::Producto,
                'descripcion' => trim($producto->nombre.($variante->nombre !== null && $variante->nombre !== '' ? ' — '.$variante->nombre : '')),
                'sku' => $variante->sku,
                'precio_lista_centavos' => $variante->precio_centavos + $cargoPersonalizacion,
                'precio_incluye_impuestos' => $producto->precio_incluye_impuestos,
                'impuesto' => $impuesto,
                'costo_unitario_estimado_centavos' => $variante->costo_estimado_centavos,
            ];
        } else {
            if (! isset($linea['precio_lista_centavos'], $linea['descripcion'], $linea['concepto'])) {
                throw ValidationException::withMessages(["{$campo}" => 'Una línea sin variante requiere concepto, descripción y precio.']);
            }

            $datos = [
                'variante_producto_id' => null,
                'concepto' => $linea['concepto'],
                'descripcion' => $linea['descripcion'],
                'sku' => $linea['sku'] ?? null,
                'precio_lista_centavos' => $linea['precio_lista_centavos'],
                'precio_incluye_impuestos' => $linea['precio_incluye_impuestos'] ?? true,
                'impuesto' => $linea['impuesto'] ?? null,
                'costo_unitario_estimado_centavos' => null,
            ];
        }

        if ($datos['precio_lista_centavos'] < 0) {
            throw ValidationException::withMessages(["{$campo}.precio" => 'El precio no puede ser negativo.']);
        }

        $importeLista = Decimal::importeCentavos($cantidad, (string) $datos['precio_lista_centavos']);
        $descuentoLinea = (int) ($linea['descuento_centavos'] ?? 0);

        if ($descuentoLinea < 0 || $descuentoLinea > $importeLista) {
            throw ValidationException::withMessages(["{$campo}.descuento" => 'El descuento de la línea no puede exceder su importe.']);
        }

        /** @var Impuesto|null $impuesto */
        $impuesto = $datos['impuesto'];

        return [
            ...$datos,
            'cantidad' => $cantidad,
            'tasa' => $impuesto !== null ? Decimal::normalizar($impuesto->tasa, Decimal::ESCALA_COSTO) : '0.000000',
            'impuesto_id' => $impuesto?->id,
            'importe_lista' => $importeLista,
            'descuento_linea_centavos' => $descuentoLinea,
            'cargo_personalizacion_centavos' => $cargoPersonalizacion,
            'personalizacion' => $personalizacion,
        ];
    }

    /**
     * @param  array<string, mixed>  $p
     * @return LineaCalculada
     */
    private function importes(array $p, int $prorrateo, int $indice): array
    {
        /** @var string $tasa */
        $tasa = $p['tasa'];
        /** @var int $importeLista */
        $importeLista = $p['importe_lista'];
        $neto = $importeLista - $p['descuento_linea_centavos'] - $prorrateo;

        if ($p['precio_incluye_impuestos']) {
            $bruto = self::baseDesdeTotal($importeLista, $tasa);
            $total = $neto;
            $subtotal = self::baseDesdeTotal($total, $tasa);
            $impuesto = $total - $subtotal;
            $precioUnitario = self::baseDesdeTotal($p['precio_lista_centavos'], $tasa);
        } else {
            $bruto = $importeLista;
            $subtotal = $neto;
            $impuesto = self::impuestoSobreBase($subtotal, $tasa);
            $total = $subtotal + $impuesto;
            $precioUnitario = $p['precio_lista_centavos'];
        }

        return [
            'variante_producto_id' => $p['variante_producto_id'],
            'concepto' => $p['concepto'],
            'descripcion' => mb_substr((string) $p['descripcion'], 0, 250),
            'sku' => $p['sku'],
            'cantidad' => $p['cantidad'],
            'precio_lista_centavos' => $p['precio_lista_centavos'],
            'precio_incluye_impuestos' => $p['precio_incluye_impuestos'],
            'precio_unitario_centavos' => $precioUnitario,
            'impuesto_id' => $p['impuesto_id'],
            'tasa_impuesto' => $tasa,
            'descuento_linea_centavos' => $p['descuento_linea_centavos'],
            'descuento_prorrateado_centavos' => $prorrateo,
            'importe_bruto_centavos' => $bruto,
            'descuento_centavos' => $bruto - $subtotal,
            'subtotal_centavos' => $subtotal,
            'impuesto_centavos' => $impuesto,
            'total_centavos' => $total,
            'costo_unitario_estimado_centavos' => $p['costo_unitario_estimado_centavos'],
            'cargo_personalizacion_centavos' => $p['cargo_personalizacion_centavos'],
            'personalizacion' => $p['personalizacion'],
            'orden' => $indice,
        ];
    }
}
