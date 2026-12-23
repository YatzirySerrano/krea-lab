<?php

namespace App\Actions\PuntoVenta;

use App\Actions\Comercial\CalcularImportesPedido;
use App\Enums\CanalPedido;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\VarianteProducto;
use App\Services\Comercial\CargadorPromociones;
use App\Services\Comercial\ContextoPromocion;
use App\Services\Comercial\LineaPromocion;
use App\Services\Comercial\MotorPromociones;
use App\Services\Comercial\ResultadoPromocion;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Calcula en el servidor una venta de mostrador: importes por línea (`CalcularImportesPedido`) con el descuento
 * manual de cada línea más el de las promociones (`MotorPromociones`). La usa la pantalla del POS para mostrar
 * totales y `RegistrarVentaMostrador` (con `bloquear = true`) para registrar exactamente lo mismo.
 *
 * @phpstan-import-type ResultadoImportes from CalcularImportesPedido
 *
 * @phpstan-type LineaMostrador array{variante: VarianteProducto, cantidad: string, descuento_manual_centavos: int}
 * @phpstan-type Cotizacion array{importes: ResultadoImportes, promociones: ResultadoPromocion, descuento_manual_centavos: int, codigos_invalidos: list<string>}
 */
class CotizarVentaMostrador
{
    public function __construct(
        private readonly CalcularImportesPedido $calcular,
        private readonly CargadorPromociones $cargador,
        private readonly MotorPromociones $motor,
    ) {}

    /**
     * @param  list<LineaMostrador>  $lineas
     * @param  list<string>  $codigosCupon
     * @return Cotizacion
     *
     * @throws ValidationException
     */
    public function ejecutar(array $lineas, array $codigosCupon = [], ?Cliente $cliente = null, bool $bloquear = false): array
    {
        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Agrega al menos un artículo.']);
        }

        $sinPromocion = $this->calcular->ejecutar(array_map(fn (array $l): array => [
            'variante' => $l['variante'], 'cantidad' => $l['cantidad'], 'descuento_centavos' => $l['descuento_manual_centavos'],
        ], $lineas));

        $lineasMotor = [];

        foreach ($lineas as $indice => $linea) {
            $calculada = $sinPromocion['lineas'][$indice];
            /** @var Producto $producto */
            $producto = $linea['variante']->producto;

            $lineasMotor[] = new LineaPromocion(
                indice: $indice,
                importeCentavos: Decimal::importeCentavos($calculada['cantidad'], (string) $calculada['precio_lista_centavos']) - $linea['descuento_manual_centavos'],
                productoId: $producto->id,
                categoriaId: $producto->categoria_producto_id,
                coleccionIds: array_values($producto->colecciones()->pluck('colecciones.id')->map(fn (mixed $id): int => (int) $id)->all()),
            );
        }

        $carga = $this->cargador->cargar(CanalPedido::PuntoVenta, $codigosCupon, $cliente, $bloquear);
        $resultado = $this->motor->evaluar(new ContextoPromocion(CanalPedido::PuntoVenta, CarbonImmutable::now(), $lineasMotor, $carga['promociones'], $cliente?->id));

        $importes = $resultado->descuentoTotalCentavos === 0 ? $sinPromocion : $this->calcular->ejecutar(array_map(fn (array $l, int $indice): array => [
            'variante' => $l['variante'],
            'cantidad' => $l['cantidad'],
            'descuento_centavos' => $l['descuento_manual_centavos'] + $resultado->descuentoDeLinea($indice),
        ], $lineas, array_keys($lineas)));

        return [
            'importes' => $importes,
            'promociones' => $resultado,
            'descuento_manual_centavos' => array_sum(array_column($lineas, 'descuento_manual_centavos')),
            'codigos_invalidos' => $carga['codigos_invalidos'],
        ];
    }
}
