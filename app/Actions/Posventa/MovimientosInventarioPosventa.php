<?php

namespace App\Actions\Posventa;

use App\Enums\CondicionDevolucion;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\LineaVenta;
use App\Models\MovimientoInventario;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Movimientos de inventario de posventa, siempre por `ServicioInventario::registrar()` y con clave idempotente.
 *
 * - Lo recibido entra como `devolucion_cliente` al costo promedio vigente (FINANCIAL_RULES §15.7) en el almacén de
 *   la salida original; si no es revendible sale de inmediato como `merma` (gasto del periodo).
 * - La pieza de reposición sale como `salida_venta`: es la re-entrega de lo vendido y su costo cae en costo de
 *   ventas, compensado por la devolución reingresada (sin doble conteo).
 *
 * Las líneas sin artículo de inventario (servicios, conceptos libres) no generan movimientos.
 */
class MovimientosInventarioPosventa
{
    public function __construct(private readonly ServicioInventario $inventario) {}

    public function reingresar(LineaVenta $linea, string $cantidad, CondicionDevolucion $condicion, Model $origen, string $clave, User $usuario, string $folio): void
    {
        [$articulo, $almacen] = $this->ubicar($linea);

        if ($articulo === null || $almacen === null) {
            return;
        }

        $this->inventario->registrar(
            $articulo, $almacen, TipoMovimientoInventario::DevolucionCliente, $cantidad,
            origen: $origen, motivo: "Devolución {$folio}", claveIdempotencia: "{$clave}:entrada", usuario: $usuario,
        );

        if ($condicion === CondicionDevolucion::Merma) {
            $this->inventario->registrar(
                $articulo, $almacen, TipoMovimientoInventario::Merma, $cantidad,
                origen: $origen, motivo: "Devolución no revendible {$folio}", claveIdempotencia: "{$clave}:merma", usuario: $usuario,
            );
        }
    }

    /**
     * @throws ValidationException
     */
    public function reponer(LineaVenta $linea, string $cantidad, Model $origen, string $clave, User $usuario, string $folio): ?MovimientoInventario
    {
        [$articulo, $almacen] = $this->ubicar($linea);

        if ($articulo === null) {
            return null;
        }

        if ($almacen === null) {
            throw ValidationException::withMessages(['almacen_id' => 'No hay un almacén predeterminado activo para la reposición.']);
        }

        return $this->inventario->registrar(
            $articulo, $almacen, TipoMovimientoInventario::SalidaVenta, $cantidad,
            origen: $origen, motivo: "Reposición {$folio}", claveIdempotencia: "{$clave}:reposicion", usuario: $usuario,
        );
    }

    /**
     * Artículo de la variante vendida y almacén de su salida original (o el predeterminado).
     *
     * @return array{0: ArticuloInventario|null, 1: Almacen|null}
     */
    private function ubicar(LineaVenta $linea): array
    {
        if ($linea->variante_producto_id === null) {
            return [null, null];
        }

        $variante = VarianteProducto::query()->withTrashed()->with('articulo')->find($linea->variante_producto_id);

        if ($variante?->articulo === null) {
            return [null, null];
        }

        $salida = MovimientoInventario::query()
            ->where('clave_idempotencia', "venta:{$linea->venta_id}:linea:{$linea->id}")
            ->first();

        $almacen = $salida !== null
            ? Almacen::query()->find($salida->almacen_id)
            : Almacen::query()->where('activo', true)->where('es_predeterminado', true)->first();

        return [$variante->articulo, $almacen];
    }
}
