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
use App\Support\Decimal;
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
 * Las líneas sin artículo de inventario (servicios, conceptos libres) no generan movimientos; las de un paquete mueven
 * sus componentes en la proporción en que salieron.
 */
class MovimientosInventarioPosventa
{
    public function __construct(private readonly ServicioInventario $inventario) {}

    public function reingresar(LineaVenta $linea, string $cantidad, CondicionDevolucion $condicion, Model $origen, string $clave, User $usuario, string $folio): void
    {
        foreach ($this->partes($linea) as [$articulo, $almacen, $factor, $sufijo]) {
            if ($almacen === null) {
                continue;
            }

            $cantidadParte = $this->cantidadParte($cantidad, $factor);

            $this->inventario->registrar(
                $articulo, $almacen, TipoMovimientoInventario::DevolucionCliente, $cantidadParte,
                origen: $origen, motivo: "Devolución {$folio}", claveIdempotencia: "{$clave}:entrada{$sufijo}", usuario: $usuario,
            );

            if ($condicion === CondicionDevolucion::Merma) {
                $this->inventario->registrar(
                    $articulo, $almacen, TipoMovimientoInventario::Merma, $cantidadParte,
                    origen: $origen, motivo: "Devolución no revendible {$folio}", claveIdempotencia: "{$clave}:merma{$sufijo}", usuario: $usuario,
                );
            }
        }
    }

    /**
     * Salida de reposición. En un paquete se reponen sus componentes; devuelve el primer movimiento.
     *
     * @throws ValidationException
     */
    public function reponer(LineaVenta $linea, string $cantidad, Model $origen, string $clave, User $usuario, string $folio): ?MovimientoInventario
    {
        $primero = null;

        foreach ($this->partes($linea) as [$articulo, $almacen, $factor, $sufijo]) {
            if ($almacen === null) {
                throw ValidationException::withMessages(['almacen_id' => 'No hay un almacén predeterminado activo para la reposición.']);
            }

            $movimiento = $this->inventario->registrar(
                $articulo, $almacen, TipoMovimientoInventario::SalidaVenta, $this->cantidadParte($cantidad, $factor),
                origen: $origen, motivo: "Reposición {$folio}", claveIdempotencia: "{$clave}:reposicion{$sufijo}", usuario: $usuario,
            );
            $primero ??= $movimiento;
        }

        return $primero;
    }

    /**
     * Artículos que salieron por la línea, con su almacén, unidades por pieza vendida y sufijo de clave.
     *
     * Un paquete no tiene existencias propias: se toman las salidas de sus componentes
     * (`venta:{id}:linea:{linea}:componente:{componente}`), con la proporción con que salieron, aunque la composición
     * del paquete haya cambiado después. Una línea normal usa el artículo de su variante (sufijo vacío, clave original).
     *
     * @return list<array{0: ArticuloInventario, 1: Almacen|null, 2: string, 3: string}>
     */
    private function partes(LineaVenta $linea): array
    {
        if ($linea->variante_producto_id === null) {
            return [];
        }

        $prefijo = "venta:{$linea->venta_id}:linea:{$linea->id}";
        $componentes = MovimientoInventario::query()
            ->where('clave_idempotencia', 'like', "{$prefijo}:componente:%")
            ->orderBy('id')
            ->get();

        if ($componentes->isNotEmpty()) {
            $vendida = Decimal::normalizar($linea->cantidad);

            return array_values($componentes->map(function (MovimientoInventario $salida) use ($vendida, $prefijo): array {
                /** @var ArticuloInventario $articulo */
                $articulo = ArticuloInventario::query()->findOrFail($salida->articulo_inventario_id);
                $unidades = Decimal::normalizar(ltrim(Decimal::normalizar($salida->cantidad), '-'));

                return [
                    $articulo,
                    Almacen::query()->find($salida->almacen_id),
                    Decimal::dividir($unidades, $vendida),
                    ':'.substr((string) $salida->clave_idempotencia, strlen($prefijo) + 1),
                ];
            })->all());
        }

        $variante = VarianteProducto::query()->withTrashed()->with('articulo')->find($linea->variante_producto_id);

        if ($variante?->articulo === null) {
            return [];
        }

        $salida = MovimientoInventario::query()->where('clave_idempotencia', $prefijo)->first();
        $almacen = $salida !== null
            ? Almacen::query()->find($salida->almacen_id)
            : Almacen::query()->where('activo', true)->where('es_predeterminado', true)->first();

        return [[$variante->articulo, $almacen, '1', '']];
    }

    private function cantidadParte(string $cantidad, string $factor): string
    {
        return Decimal::normalizar(Decimal::multiplicar(Decimal::normalizar($cantidad), $factor), Decimal::ESCALA_CANTIDAD);
    }
}
