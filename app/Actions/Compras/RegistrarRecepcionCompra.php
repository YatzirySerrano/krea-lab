<?php

namespace App\Actions\Compras;

use App\Actions\Finanzas\RegistrarDocumentoCompra;
use App\Actions\Inventario\GestionarLotes;
use App\Enums\EstadoOrdenCompra;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\LineaOrdenCompra;
use App\Models\LineaRecepcionCompra;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompra;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Services\Finanzas\RangoComercial;
use App\Services\Folios\GeneradorFolios;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra una recepción total o parcial: crea la recepción, sus líneas y los movimientos de entrada
 * (costo real de adquisición, idempotentes por línea de recepción) y actualiza el estado de la orden.
 * En la misma transacción genera la cuenta por pagar de lo recibido con `RegistrarDocumentoCompra`
 * (FINANCIAL_RULES §2.2: inventario y CxP nacen juntos; idempotente por recepción).
 */
class RegistrarRecepcionCompra
{
    public function __construct(
        private readonly ServicioInventario $inventario,
        private readonly GeneradorFolios $folios,
        private readonly GestionarLotes $lotes,
        private readonly RegistrarDocumentoCompra $documentos,
    ) {}

    /**
     * Cada línea puede indicar la ubicación interna destino y, si el artículo controla lotes, el código del lote
     * (obligatorio en ese caso; se registra si no existe con sus fechas).
     *
     * @param  list<array{linea_orden_compra_id: int, cantidad: string|int|float, costo_unitario?: string|int|float|null, ubicacion_almacen_id?: int|null, lote_codigo?: string|null, lote_fecha_fabricacion?: string|null, lote_fecha_caducidad?: string|null}>  $lineas
     */
    public function ejecutar(OrdenCompra $orden, array $lineas, Almacen $almacen, string $fecha, User $actor, ?string $notas = null): RecepcionCompra
    {
        return DB::transaction(function () use ($orden, $lineas, $almacen, $fecha, $actor, $notas): RecepcionCompra {
            /** @var OrdenCompra $orden */
            $orden = OrdenCompra::query()->whereKey($orden->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($orden->estado, [EstadoOrdenCompra::Enviada, EstadoOrdenCompra::RecibidaParcial], true)) {
                throw ValidationException::withMessages(['estado' => 'Solo se reciben órdenes enviadas o parcialmente recibidas.']);
            }

            // Se conservan los índices originales para que los errores apunten a la fila correcta del formulario.
            $lineas = array_filter($lineas, fn (array $l): bool => Decimal::esPositivo(Decimal::normalizar((string) $l['cantidad'])));

            if ($lineas === []) {
                throw ValidationException::withMessages(['lineas' => 'Indica al menos una cantidad recibida.']);
            }

            // Mismo instante que la cuenta por pagar (`RegistrarDocumentoCompra`): inventario y CxP caen en el mismo periodo.
            $fechaMovimiento = RangoComercial::instanteDe(CarbonImmutable::parse($fecha)->toDateString());

            $recepcion = RecepcionCompra::query()->create([
                'folio' => $this->folios->siguiente('recepcion_compra'),
                'orden_compra_id' => $orden->id,
                'almacen_id' => $almacen->id,
                'fecha' => $fecha,
                'notas' => $notas,
                'recibida_por' => $actor->getKey(),
            ]);

            foreach ($lineas as $indice => $datos) {
                /** @var LineaOrdenCompra $lineaOrden */
                $lineaOrden = $orden->lineas()->whereKey($datos['linea_orden_compra_id'])->lockForUpdate()->firstOrFail();
                $cantidad = Decimal::normalizar((string) $datos['cantidad']);
                $pendiente = Decimal::restar(Decimal::normalizar($lineaOrden->cantidad), Decimal::normalizar($lineaOrden->cantidad_recibida));

                if (Decimal::comparar($cantidad, $pendiente) > 0) {
                    throw ValidationException::withMessages([
                        "lineas.{$indice}.cantidad" => "No puedes recibir más de lo pendiente ({$pendiente}) para «{$lineaOrden->descripcion}».",
                    ]);
                }

                $costo = isset($datos['costo_unitario'])
                    ? Decimal::normalizar((string) $datos['costo_unitario'], Decimal::ESCALA_COSTO)
                    : Decimal::normalizar($lineaOrden->costo_unitario, Decimal::ESCALA_COSTO);

                $lineaRecepcion = LineaRecepcionCompra::query()->create([
                    'recepcion_compra_id' => $recepcion->id,
                    'linea_orden_compra_id' => $lineaOrden->id,
                    'cantidad' => $cantidad,
                    'costo_unitario' => $costo,
                ]);

                $articulo = $lineaOrden->articulo()->firstOrFail();
                $lote = $this->lotes->resolver(
                    $articulo,
                    $datos['lote_codigo'] ?? null,
                    esEntrada: true,
                    fechas: ['fecha_fabricacion' => $datos['lote_fecha_fabricacion'] ?? null, 'fecha_caducidad' => $datos['lote_fecha_caducidad'] ?? null],
                    campo: "lineas.{$indice}.lote_codigo",
                );
                $ubicacionId = $datos['ubicacion_almacen_id'] ?? null;

                $this->inventario->registrar(
                    articulo: $articulo,
                    almacen: $almacen,
                    tipo: TipoMovimientoInventario::EntradaCompra,
                    cantidad: $cantidad,
                    costoUnitario: $costo,
                    origen: $lineaRecepcion,
                    motivo: "Recepción {$recepcion->folio} de {$orden->folio}",
                    claveIdempotencia: "recepcion_compra_linea:{$lineaRecepcion->id}",
                    usuario: $actor,
                    ubicacion: $ubicacionId === null ? null : UbicacionAlmacen::query()->findOrFail($ubicacionId),
                    lote: $lote,
                    fecha: $fechaMovimiento,
                );

                $lineaOrden->forceFill(['cantidad_recibida' => Decimal::sumar(Decimal::normalizar($lineaOrden->cantidad_recibida), $cantidad)])->save();

                $orden->proveedor?->articulos()->syncWithoutDetaching([
                    $lineaOrden->articulo_inventario_id => ['costo_referencia' => $costo],
                ]);
            }

            $completa = $orden->lineas()->get()->every(
                fn (LineaOrdenCompra $l): bool => Decimal::comparar(Decimal::normalizar($l->cantidad_recibida), Decimal::normalizar($l->cantidad)) >= 0,
            );
            $orden->update(['estado' => $completa ? EstadoOrdenCompra::Recibida : EstadoOrdenCompra::RecibidaParcial]);
            $this->documentos->ejecutar($recepcion, $actor);

            return $recepcion;
        });
    }
}
