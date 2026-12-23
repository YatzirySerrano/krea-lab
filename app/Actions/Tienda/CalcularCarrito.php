<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\CalcularImportesPedido;
use App\Enums\TipoMultimedia;
use App\Models\Carrito;
use App\Models\LineaCarrito;
use App\Models\VarianteProducto;
use App\Services\Comercial\ResultadoPromocion;
use App\Services\Contenido\SerializadorMedios;
use App\Services\Tienda\DisponibilidadCompra;
use App\Services\Tienda\PresentadorProductos;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * Recalcula el carrito en el servidor con `CalcularImportesPedido` (mismo cálculo que el pedido): precio vigente de
 * la variante + cargos de personalización validados. Cada línea se valida por separado para mostrar su problema
 * (agotado, sin precio, personalización inválida, producto retirado) sin bloquear las demás; el carrito solo se
 * puede comprar si todas las líneas son válidas.
 *
 * Promociones y cupón (`PromocionesPedidoTienda`, canal `tienda_en_linea`): se evalúan aquí sobre las líneas válidas
 * y su descuento entra como `descuento_centavos` de cada entrada, así el pedido registra exactamente lo mostrado.
 * `subtotalCentavos` = Σ importes de lista; `totalCentavos` = con descuentos. Con `bloquear = true` (transacción
 * del checkout) las promociones y cupones quedan bloqueados para respetar sus límites.
 *
 * @phpstan-import-type Medio from SerializadorMedios
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 * @phpstan-import-type LineaCalculada from CalcularImportesPedido
 *
 * @phpstan-type LineaPresentada array{id: int, varianteId: int, producto: string, variante: string|null, sku: string|null, url: string|null, medio: Medio|null, cantidad: int, maximo: int, precioUnitarioCentavos: int|null, totalCentavos: int|null, descuentoCentavos: int, personalizacion: list<array{etiqueta: string, valor: string}>, error: string|null}
 * @phpstan-type PromocionPresentada array{nombre: string, descuentoCentavos: int, codigoCupon: string|null}
 * @phpstan-type CuponPresentado array{codigo: string, aplicado: bool, mensaje: string|null}
 * @phpstan-type ResumenCarrito array{lineas: list<LineaPresentada>, subtotalCentavos: int, descuentoCentavos: int, totalCentavos: int, impuestoCentavos: int, cantidad: int, puedeComprar: bool, entradas: list<LineaEntrada>, pesoGramos: string, pesoCompleto: bool, promociones: list<PromocionPresentada>, cupon: CuponPresentado|null, resultadoPromociones: ResultadoPromocion|null}
 */
class CalcularCarrito
{
    public function __construct(
        private readonly CalcularImportesPedido $importes,
        private readonly GestionarCarrito $carritos,
        private readonly DisponibilidadCompra $disponibilidad,
        private readonly PresentadorProductos $presentador,
        private readonly PromocionesPedidoTienda $promociones,
        private readonly ClienteDeUsuario $clientes,
    ) {}

    /**
     * @return ResumenCarrito
     */
    public function ejecutar(?Carrito $carrito, bool $bloquear = false): array
    {
        $lineas = $carrito === null ? collect() : $carrito->lineas()->orderBy('id')->get();
        $variantes = VarianteProducto::query()
            ->withTrashed()
            ->whereIn('id', $lineas->pluck('variante_producto_id')->all() ?: [0])
            ->with(['producto' => fn ($q) => $q->withTrashed()->with(['multimedia' => fn (HasMany $m) => $m->where('tipo', TipoMultimedia::Imagen)->orderByDesc('es_principal')->orderBy('orden')]), 'articulo'])
            ->get()
            ->keyBy('id');

        $presentadas = [];
        $entradas = [];
        $calculadas = [];
        $variantesEntradas = [];
        $posiciones = [];
        $total = 0;
        $impuesto = 0;
        $cantidad = 0;
        $peso = '0';
        $pesoCompleto = true;

        foreach ($lineas as $linea) {
            /** @var LineaCarrito $linea */
            $variante = $variantes->get($linea->variante_producto_id);

            if ($variante === null) {
                continue;
            }

            [$presentada, $impuestoLinea, $entrada, $calculada] = $this->linea($linea, $variante);
            $presentadas[] = $presentada;
            $cantidad += $linea->cantidad;

            if ($entrada !== null && $calculada !== null) {
                $entradas[] = $entrada;
                $calculadas[] = $calculada;
                $variantesEntradas[] = $variante;
                $posiciones[] = count($presentadas) - 1;
                $total += (int) $presentada['totalCentavos'];
                $impuesto += $impuestoLinea;
            }

            if ($variante->peso_gramos === null) {
                $pesoCompleto = false;
            } else {
                $peso = Decimal::sumar($peso, Decimal::multiplicar(Decimal::normalizar($variante->peso_gramos), (string) $linea->cantidad, Decimal::ESCALA_CANTIDAD));
            }
        }

        $subtotal = $total;
        $codigo = $carrito?->codigo_cupon;
        $resultado = null;
        $cupon = null;

        if ($entradas !== []) {
            $cliente = $carrito?->usuario_id !== null && $carrito->usuario !== null ? $this->clientes->obtener($carrito->usuario) : null;
            $evaluacion = $this->promociones->evaluar($variantesEntradas, $calculadas, $codigo, $cliente, $bloquear);
            $resultado = $evaluacion['resultado'];
            $motivo = PromocionesPedidoTienda::motivoCupon($evaluacion, $codigo);
            $cupon = $codigo !== null && $codigo !== '' ? ['codigo' => $codigo, 'aplicado' => $motivo === null, 'mensaje' => $motivo] : null;

            if ($resultado->descuentoTotalCentavos > 0) {
                foreach ($entradas as $indice => $entrada) {
                    $entradas[$indice]['descuento_centavos'] = $resultado->descuentoDeLinea($indice);
                }

                $conDescuento = $this->importes->ejecutar($entradas);
                $total = $conDescuento['total_centavos'];
                $impuesto = $conDescuento['impuesto_centavos'];

                $descuentos = [];

                foreach ($posiciones as $indice => $posicion) {
                    $descuentos[$posicion] = $resultado->descuentoDeLinea($indice);
                }

                $presentadas = array_map(fn (array $presentada, int $posicion): array => [...$presentada, 'descuentoCentavos' => $descuentos[$posicion] ?? 0], $presentadas, array_keys($presentadas));
            }
        } elseif ($codigo !== null && $codigo !== '') {
            $cupon = ['codigo' => $codigo, 'aplicado' => false, 'mensaje' => null];
        }

        return [
            'lineas' => $presentadas,
            'subtotalCentavos' => $subtotal,
            'descuentoCentavos' => $resultado->descuentoTotalCentavos ?? 0,
            'totalCentavos' => $total,
            'impuestoCentavos' => $impuesto,
            'cantidad' => $cantidad,
            'puedeComprar' => $presentadas !== [] && count($entradas) === count($presentadas),
            'entradas' => $entradas,
            'pesoGramos' => $peso,
            'pesoCompleto' => $pesoCompleto,
            'promociones' => $resultado === null ? [] : array_map(fn ($a): array => ['nombre' => $a->nombre, 'descuentoCentavos' => $a->descuentoCentavos, 'codigoCupon' => $a->codigoCupon], $resultado->aplicadas),
            'cupon' => $cupon,
            'resultadoPromociones' => $resultado,
        ];
    }

    /**
     * @return array{0: LineaPresentada, 1: int, 2: LineaEntrada|null, 3: LineaCalculada|null}
     */
    private function linea(LineaCarrito $linea, VarianteProducto $variante): array
    {
        $producto = $variante->producto;
        $error = null;
        $entrada = null;
        $calculada = null;
        $maximo = $this->disponibilidad->maximo($variante);

        try {
            $this->carritos->asegurarVendible($variante);

            if ($maximo !== null && $linea->cantidad > $maximo) {
                throw ValidationException::withMessages(['cantidad' => $maximo <= 0 ? 'Agotado.' : "Solo hay {$maximo} disponibles."]);
            }

            $entrada = ['variante' => $variante, 'cantidad' => (string) $linea->cantidad, 'personalizacion' => $linea->personalizacion ?? []];
            $calculada = $this->importes->ejecutar([$entrada])['lineas'][0];
        } catch (ValidationException $excepcion) {
            $error = collect($excepcion->errors())->flatten()->first();
            $entrada = null;
        }

        $personalizacion = [];

        foreach ($calculada['personalizacion']['valores'] ?? [] as $valor) {
            $personalizacion[] = ['etiqueta' => $valor['etiqueta'], 'valor' => $valor['valor']];
        }

        return [[
            'id' => $linea->id,
            'varianteId' => $variante->id,
            'producto' => $producto->nombre,
            'variante' => $variante->nombre !== null && $variante->nombre !== '' ? $variante->nombre : null,
            'sku' => $variante->sku,
            'url' => $producto->trashed() ? null : route('tienda.productos.show', $producto->slug),
            'medio' => $this->presentador->imagenPrincipal($producto),
            'cantidad' => $linea->cantidad,
            'maximo' => $maximo === null ? GestionarCarrito::cantidadMaxima() : max(0, min($maximo, GestionarCarrito::cantidadMaxima())),
            'precioUnitarioCentavos' => $calculada['precio_lista_centavos'] ?? ($variante->precio_centavos > 0 ? $variante->precio_centavos : null),
            'totalCentavos' => $calculada['total_centavos'] ?? null,
            'descuentoCentavos' => 0,
            'personalizacion' => $personalizacion,
            'error' => is_string($error) ? $error : null,
        ], (int) ($calculada['impuesto_centavos'] ?? 0), $entrada, $entrada !== null ? $calculada : null];
    }
}
