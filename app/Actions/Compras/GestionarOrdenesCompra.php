<?php

namespace App\Actions\Compras;

use App\Enums\EstadoCotizacionProveedor;
use App\Enums\EstadoOrdenCompra;
use App\Enums\EstadoSolicitudCompra;
use App\Models\ArticuloInventario;
use App\Models\CotizacionProveedor;
use App\Models\Impuesto;
use App\Models\LineaOrdenCompra;
use App\Models\OrdenCompra;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de órdenes de compra. Los importes se calculan siempre en el servidor:
 * subtotal_linea = redondeo(cantidad × costo_unitario); impuesto_linea = redondeo(subtotal_linea × tasa).
 * Una orden de compra NO es un egreso: la cuenta por pagar nace con la factura/recepción en finanzas.
 */
class GestionarOrdenesCompra
{
    public function __construct(private readonly GeneradorFolios $folios) {}

    /**
     * @param  array{proveedor_id: int, almacen_id: int, solicitud_compra_id?: int|null, fecha_emision: string, fecha_esperada?: string|null, notas?: string|null, lineas: list<array{articulo_inventario_id: int, descripcion?: string|null, cantidad: string|int|float, costo_unitario: string|int|float, impuesto_id?: int|null}>}  $datos
     */
    public function crear(array $datos, User $actor): OrdenCompra
    {
        return DB::transaction(function () use ($datos, $actor): OrdenCompra {
            $orden = OrdenCompra::query()->create([
                'folio' => $this->folios->siguiente('orden_compra'),
                'proveedor_id' => $datos['proveedor_id'],
                'almacen_id' => $datos['almacen_id'],
                'solicitud_compra_id' => $datos['solicitud_compra_id'] ?? null,
                'estado' => EstadoOrdenCompra::Borrador,
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_esperada' => $datos['fecha_esperada'] ?? null,
                'notas' => $datos['notas'] ?? null,
                'creada_por' => $actor->getKey(),
            ]);

            $this->reemplazarLineas($orden, $datos['lineas']);

            return $orden->refresh();
        });
    }

    /**
     * @param  array{proveedor_id: int, almacen_id: int, fecha_emision: string, fecha_esperada?: string|null, notas?: string|null, lineas: list<array{articulo_inventario_id: int, descripcion?: string|null, cantidad: string|int|float, costo_unitario: string|int|float, impuesto_id?: int|null}>}  $datos
     */
    public function actualizar(OrdenCompra $orden, array $datos): OrdenCompra
    {
        $this->asegurarEstado($orden, [EstadoOrdenCompra::Borrador], 'Solo se editan órdenes en borrador.');

        return DB::transaction(function () use ($orden, $datos): OrdenCompra {
            $orden->fill([
                'proveedor_id' => $datos['proveedor_id'],
                'almacen_id' => $datos['almacen_id'],
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_esperada' => $datos['fecha_esperada'] ?? null,
                'notas' => $datos['notas'] ?? null,
            ])->save();

            $this->reemplazarLineas($orden, $datos['lineas']);

            return $orden->refresh();
        });
    }

    public function enviar(OrdenCompra $orden): void
    {
        $this->asegurarEstado($orden, [EstadoOrdenCompra::Borrador], 'Solo se envían órdenes en borrador.');

        if (! $orden->lineas()->exists()) {
            throw ValidationException::withMessages(['lineas' => 'La orden no tiene líneas.']);
        }

        $orden->update(['estado' => EstadoOrdenCompra::Enviada]);
    }

    public function cancelar(OrdenCompra $orden, string $motivo): void
    {
        $this->asegurarEstado($orden, [EstadoOrdenCompra::Borrador, EstadoOrdenCompra::Enviada], 'Solo se cancelan órdenes sin recepciones.');

        if ($orden->recepciones()->exists()) {
            throw ValidationException::withMessages(['estado' => 'La orden ya tiene recepciones; registra una devolución al proveedor.']);
        }

        DB::transaction(function () use ($orden, $motivo): void {
            $orden->update(['estado' => EstadoOrdenCompra::Cancelada, 'motivo_cancelacion' => $motivo]);

            // La solicitud y la cotización de origen vuelven a estar disponibles para generar otra orden.
            CotizacionProveedor::query()->where('orden_compra_id', $orden->id)->lockForUpdate()->get()
                ->each(fn (CotizacionProveedor $cotizacion) => $cotizacion->update([
                    'estado' => EstadoCotizacionProveedor::Seleccionada,
                    'orden_compra_id' => null,
                ]));

            if ($orden->solicitud_compra_id !== null) {
                SolicitudCompra::query()->whereKey($orden->solicitud_compra_id)->where('estado', EstadoSolicitudCompra::Convertida)->lockForUpdate()->get()
                    ->each(fn (SolicitudCompra $solicitud) => $solicitud->update(['estado' => EstadoSolicitudCompra::Aprobada]));
            }
        });
    }

    /**
     * @param  list<array{articulo_inventario_id: int, descripcion?: string|null, cantidad: string|int|float, costo_unitario: string|int|float, impuesto_id?: int|null}>  $lineas
     */
    private function reemplazarLineas(OrdenCompra $orden, array $lineas): void
    {
        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Agrega al menos una línea.']);
        }

        $orden->lineas()->delete();
        $subtotal = 0;
        $impuestos = 0;

        foreach ($lineas as $linea) {
            $articulo = ArticuloInventario::query()->with(['material', 'variante.producto'])->findOrFail($linea['articulo_inventario_id']);
            $cantidad = Decimal::normalizar((string) $linea['cantidad']);
            $costo = Decimal::normalizar((string) $linea['costo_unitario'], Decimal::ESCALA_COSTO);
            $tasa = isset($linea['impuesto_id'])
                ? Decimal::normalizar(Impuesto::query()->findOrFail($linea['impuesto_id'])->tasa, Decimal::ESCALA_COSTO)
                : '0';

            $subtotalLinea = Decimal::importeCentavos($cantidad, $costo);
            $impuestoLinea = Decimal::redondearEntero(Decimal::multiplicar((string) $subtotalLinea, $tasa));

            LineaOrdenCompra::query()->create([
                'orden_compra_id' => $orden->id,
                'articulo_inventario_id' => $articulo->id,
                'descripcion' => $linea['descripcion'] ?? $articulo->material->nombre ?? $articulo->variante->producto->nombre ?? 'Artículo',
                'cantidad' => $cantidad,
                'costo_unitario' => $costo,
                'impuesto_id' => $linea['impuesto_id'] ?? null,
                'tasa_impuesto' => $tasa,
                'subtotal_centavos' => $subtotalLinea,
                'impuestos_centavos' => $impuestoLinea,
            ]);

            $subtotal += $subtotalLinea;
            $impuestos += $impuestoLinea;
        }

        $orden->forceFill([
            'subtotal_centavos' => $subtotal,
            'impuestos_centavos' => $impuestos,
            'total_centavos' => $subtotal + $impuestos,
        ])->save();
    }

    /**
     * @param  list<EstadoOrdenCompra>  $permitidos
     */
    private function asegurarEstado(OrdenCompra $orden, array $permitidos, string $mensaje): void
    {
        if (! in_array($orden->estado, $permitidos, true)) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }
    }
}
