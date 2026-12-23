<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\CalcularImportesPedido;
use App\Enums\TipoMultimedia;
use App\Models\Carrito;
use App\Models\LineaCarrito;
use App\Models\VarianteProducto;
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
 * @phpstan-import-type Medio from SerializadorMedios
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 *
 * @phpstan-type LineaPresentada array{id: int, varianteId: int, producto: string, variante: string|null, sku: string|null, url: string|null, medio: Medio|null, cantidad: int, maximo: int, precioUnitarioCentavos: int|null, totalCentavos: int|null, personalizacion: list<array{etiqueta: string, valor: string}>, error: string|null}
 * @phpstan-type ResumenCarrito array{lineas: list<LineaPresentada>, totalCentavos: int, impuestoCentavos: int, cantidad: int, puedeComprar: bool, entradas: list<LineaEntrada>, pesoGramos: string, pesoCompleto: bool}
 */
class CalcularCarrito
{
    public function __construct(
        private readonly CalcularImportesPedido $importes,
        private readonly GestionarCarrito $carritos,
        private readonly DisponibilidadCompra $disponibilidad,
        private readonly PresentadorProductos $presentador,
    ) {}

    /**
     * @return ResumenCarrito
     */
    public function ejecutar(?Carrito $carrito): array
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

            [$presentada, $impuestoLinea, $entrada] = $this->linea($linea, $variante);
            $presentadas[] = $presentada;
            $cantidad += $linea->cantidad;

            if ($entrada !== null) {
                $entradas[] = $entrada;
                $total += (int) $presentada['totalCentavos'];
                $impuesto += $impuestoLinea;
            }

            if ($variante->peso_gramos === null) {
                $pesoCompleto = false;
            } else {
                $peso = Decimal::sumar($peso, Decimal::multiplicar(Decimal::normalizar($variante->peso_gramos), (string) $linea->cantidad, Decimal::ESCALA_CANTIDAD));
            }
        }

        return [
            'lineas' => $presentadas,
            'totalCentavos' => $total,
            'impuestoCentavos' => $impuesto,
            'cantidad' => $cantidad,
            'puedeComprar' => $presentadas !== [] && count($entradas) === count($presentadas),
            'entradas' => $entradas,
            'pesoGramos' => $peso,
            'pesoCompleto' => $pesoCompleto,
        ];
    }

    /**
     * @return array{0: LineaPresentada, 1: int, 2: LineaEntrada|null}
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
            'personalizacion' => $personalizacion,
            'error' => is_string($error) ? $error : null,
        ], (int) ($calculada['impuesto_centavos'] ?? 0), $entrada];
    }
}
