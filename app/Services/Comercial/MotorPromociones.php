<?php

namespace App\Services\Comercial;

use App\Actions\Catalogo\Importe;
use App\Enums\AlcancePromocion;
use App\Enums\TipoDescuentoPromocion;
use App\Support\Decimal;

/**
 * Motor de promociones **puro** (sin base de datos ni reloj): misma entrada, misma salida. Lo usan el punto de venta
 * y, cuando se integre, el checkout de la tienda en línea. La carga de promociones, cupones y usos restantes la hace
 * `CargadorPromociones`; el registro del uso, la Action de venta en su transacción.
 *
 * Reglas:
 * 1. Elegibilidad: canal, vigencia `[inicia_en, termina_en)` en UTC, cupón si se requiere, usos restantes (total y
 *    por cliente; con límite por cliente y sin cliente identificado no aplica), mínimo de compra contra el total de
 *    la compra (Σ importes de todas las líneas, ya con descuentos manuales) y al menos una línea elegible.
 * 2. Base de cada promoción = Σ importes restantes de sus líneas elegibles (lo que dejaron las promociones previas).
 * 3. Porcentaje: `round_half_up(base × porcentaje / 100)` con BCMath, **una vez por promoción** (no por línea).
 *    Monto fijo: `min(monto, base)`. El descuento nunca excede la base: ningún precio queda negativo.
 * 4. Reparto a líneas proporcional a su importe restante con **residuo mayor** (Σ = descuento exacto; empates a
 *    favor de la línea anterior). Cada parte ≤ importe restante de la línea.
 * 5. Acumulabilidad: las acumulables se aplican en cascada por `prioridad` descendente e `id` ascendente. Una no
 *    acumulable se aplica sola. Se elige la opción de mayor descuento total: el conjunto de acumulables o la mejor
 *    no acumulable (empate: el conjunto de acumulables). Las que pierden quedan rechazadas con su motivo.
 */
class MotorPromociones
{
    public function evaluar(ContextoPromocion $contexto): ResultadoPromocion
    {
        $total = $contexto->totalCentavos();
        $rechazadas = [];
        $acumulables = [];
        $exclusivas = [];

        foreach ($contexto->promociones as $promocion) {
            $motivo = $this->motivoNoElegible($promocion, $contexto, $total);

            if ($motivo !== null) {
                $rechazadas[] = new PromocionRechazada($promocion->id, $promocion->nombre, $motivo, $promocion->codigoCupon);

                continue;
            }

            if ($promocion->acumulable) {
                $acumulables[] = $promocion;
            } else {
                $exclusivas[] = $promocion;
            }
        }

        $ordenar = fn (PromocionEvaluable $a, PromocionEvaluable $b): int => $b->prioridad <=> $a->prioridad ?: $a->id <=> $b->id;
        usort($acumulables, $ordenar);
        usort($exclusivas, $ordenar);

        [$opcionAcumulable, $sinBase] = $this->aplicarEnCascada($acumulables, $contexto->lineas);
        $mejorExclusiva = [];
        $sinBaseExclusivas = [];

        foreach ($exclusivas as $promocion) {
            [$aplicada, $sinBaseActual] = $this->aplicarEnCascada([$promocion], $contexto->lineas);
            $sinBaseExclusivas = [...$sinBaseExclusivas, ...$sinBaseActual];

            if ($aplicada !== [] && $this->suma($aplicada) > $this->suma($mejorExclusiva)) {
                $mejorExclusiva = $aplicada;
            }
        }

        $elegidas = $this->suma($mejorExclusiva) > $this->suma($opcionAcumulable) ? $mejorExclusiva : $opcionAcumulable;
        $idsElegidos = array_map(fn (DescuentoAplicado $d): int => $d->promocionId, $elegidas);

        foreach ([...$sinBase, ...$sinBaseExclusivas] as $promocion) {
            $rechazadas[] = new PromocionRechazada($promocion->id, $promocion->nombre, 'Ninguna línea de la compra es elegible.', $promocion->codigoCupon);
        }

        foreach ([...$acumulables, ...$exclusivas] as $promocion) {
            $sinLinea = in_array($promocion, [...$sinBase, ...$sinBaseExclusivas], true);

            if (! $sinLinea && ! in_array($promocion->id, $idsElegidos, true)) {
                $rechazadas[] = new PromocionRechazada($promocion->id, $promocion->nombre, 'No es acumulable con la promoción de mayor descuento aplicada.', $promocion->codigoCupon);
            }
        }

        $porLinea = [];

        foreach ($contexto->lineas as $linea) {
            $porLinea[$linea->indice] = 0;
        }

        foreach ($elegidas as $aplicada) {
            foreach ($aplicada->porLinea as $indice => $monto) {
                $porLinea[$indice] += $monto;
            }
        }

        return new ResultadoPromocion($elegidas, $rechazadas, $porLinea, $this->suma($elegidas));
    }

    private function motivoNoElegible(PromocionEvaluable $promocion, ContextoPromocion $contexto, int $total): ?string
    {
        return match (true) {
            ! in_array($contexto->canal, $promocion->canales, true) => 'No aplica en este canal de venta.',
            $contexto->instante->lessThan($promocion->iniciaEn) => 'La promoción aún no inicia.',
            $promocion->terminaEn !== null && $contexto->instante->greaterThanOrEqualTo($promocion->terminaEn) => 'La promoción ya terminó.',
            $promocion->requiereCupon && $promocion->cuponId === null => 'Requiere un cupón.',
            $promocion->usosRestantes !== null && $promocion->usosRestantes <= 0 => 'Se agotaron los usos disponibles.',
            $promocion->limitaPorCliente && $contexto->clienteId === null => 'Requiere identificar al cliente (límite de usos por cliente).',
            $promocion->usosRestantesCliente !== null && $promocion->usosRestantesCliente <= 0 => 'El cliente ya alcanzó el límite de usos.',
            $total < $promocion->minimoCompraCentavos => 'La compra no alcanza el mínimo de $'.Importe::aPesos($promocion->minimoCompraCentavos).'.',
            $promocion->tipoDescuento === TipoDescuentoPromocion::Porcentaje && ($promocion->porcentaje === null || ! Decimal::esPositivo($promocion->porcentaje) || Decimal::comparar($promocion->porcentaje, '100') > 0) => 'Porcentaje inválido.',
            $promocion->tipoDescuento === TipoDescuentoPromocion::MontoFijo && ($promocion->montoCentavos === null || $promocion->montoCentavos <= 0) => 'Monto inválido.',
            default => null,
        };
    }

    /**
     * Aplica las promociones en orden sobre los importes restantes.
     *
     * @param  list<PromocionEvaluable>  $promociones
     * @param  list<LineaPromocion>  $lineas
     * @return array{0: list<DescuentoAplicado>, 1: list<PromocionEvaluable>} Aplicadas y las que no tuvieron base.
     */
    private function aplicarEnCascada(array $promociones, array $lineas): array
    {
        $restantes = [];

        foreach ($lineas as $linea) {
            $restantes[$linea->indice] = max(0, $linea->importeCentavos);
        }

        $aplicadas = [];
        $sinBase = [];

        foreach ($promociones as $promocion) {
            $elegibles = array_values(array_filter($lineas, fn (LineaPromocion $l): bool => $restantes[$l->indice] > 0 && $this->esElegible($promocion, $l)));
            $pesos = array_map(fn (LineaPromocion $l): int => $restantes[$l->indice], $elegibles);
            $base = array_sum($pesos);
            $descuento = min($base, $this->descuento($promocion, $base));

            if ($descuento <= 0) {
                $sinBase[] = $promocion;

                continue;
            }

            $partes = self::residuoMayor($descuento, $pesos);
            $porLinea = [];

            foreach ($elegibles as $posicion => $linea) {
                if ($partes[$posicion] > 0) {
                    $porLinea[$linea->indice] = $partes[$posicion];
                    $restantes[$linea->indice] -= $partes[$posicion];
                }
            }

            $aplicadas[] = new DescuentoAplicado($promocion->id, $promocion->nombre, $descuento, $porLinea, $promocion->cuponId, $promocion->codigoCupon);
        }

        return [$aplicadas, $sinBase];
    }

    private function esElegible(PromocionEvaluable $promocion, LineaPromocion $linea): bool
    {
        return match ($promocion->alcance) {
            AlcancePromocion::Pedido => true,
            AlcancePromocion::Productos => $linea->productoId !== null && in_array($linea->productoId, $promocion->objetivoIds, true),
            AlcancePromocion::Categorias => $linea->categoriaId !== null && in_array($linea->categoriaId, $promocion->objetivoIds, true),
            AlcancePromocion::Colecciones => array_intersect($linea->coleccionIds, $promocion->objetivoIds) !== [],
        };
    }

    private function descuento(PromocionEvaluable $promocion, int $base): int
    {
        if ($base <= 0) {
            return 0;
        }

        if ($promocion->tipoDescuento === TipoDescuentoPromocion::MontoFijo) {
            return (int) $promocion->montoCentavos;
        }

        $fraccion = Decimal::dividir(Decimal::normalizar((string) $promocion->porcentaje, Decimal::ESCALA_COSTO), '100', 10);

        return Decimal::redondearEntero(Decimal::multiplicar((string) $base, $fraccion, 10));
    }

    /**
     * Reparte `$monto` (≤ Σ pesos) proporcional a `$pesos` con residuo mayor, con aritmética entera de BCMath.
     *
     * @param  list<int>  $pesos
     * @return list<int>
     */
    public static function residuoMayor(int $monto, array $pesos): array
    {
        $total = array_sum($pesos);

        if ($monto <= 0 || $total <= 0) {
            return array_fill(0, count($pesos), 0);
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
     * @param  list<DescuentoAplicado>  $aplicadas
     */
    private function suma(array $aplicadas): int
    {
        return array_sum(array_map(fn (DescuentoAplicado $d): int => $d->descuentoCentavos, $aplicadas));
    }
}
