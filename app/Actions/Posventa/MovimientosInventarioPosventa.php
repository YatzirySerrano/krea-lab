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
        foreach ($this->grupos($linea) as $grupo) {
            $entradas = $grupo['piezas'] === []
                ? [$this->inventario->registrar(
                    $grupo['articulo'], $grupo['almacen'], TipoMovimientoInventario::DevolucionCliente, $this->cantidadParte($cantidad, $grupo['factor']),
                    origen: $origen, motivo: "Devolución {$folio}", claveIdempotencia: "{$clave}:entrada{$grupo['sufijo']}", usuario: $usuario,
                )]
                : $this->inventario->reintegrarEnOrigen(
                    $grupo['piezas'], TipoMovimientoInventario::DevolucionCliente, $this->cantidadParte($cantidad, $grupo['factor']),
                    "{$clave}:entrada{$grupo['sufijo']}", origen: $origen, motivo: "Devolución {$folio}", usuario: $usuario,
                );

            if ($condicion === CondicionDevolucion::Merma) {
                foreach ($entradas as $entrada) {
                    $this->inventario->registrar(
                        $entrada->articulo, $entrada->almacen, TipoMovimientoInventario::Merma, Decimal::normalizar($entrada->cantidad),
                        origen: $origen, motivo: "Devolución no revendible {$folio}", claveIdempotencia: "{$entrada->clave_idempotencia}:merma", usuario: $usuario,
                        ubicacion: $entrada->ubicacion, lote: $entrada->lote,
                    );
                }
            }
        }
    }

    /**
     * Salida de reposición, repartida por ubicación y lote (FEFO) sobre lo no reservado. En un paquete se reponen sus
     * componentes; devuelve el primer movimiento.
     *
     * @throws ValidationException
     */
    public function reponer(LineaVenta $linea, string $cantidad, Model $origen, string $clave, User $usuario, string $folio): ?MovimientoInventario
    {
        $primero = null;

        foreach ($this->grupos($linea) as $grupo) {
            $piezas = $this->inventario->registrarSalidaRepartida(
                $grupo['articulo'], $grupo['almacen'], TipoMovimientoInventario::SalidaVenta, $this->cantidadParte($cantidad, $grupo['factor']),
                "{$clave}:reposicion{$grupo['sufijo']}", origen: $origen, motivo: "Reposición {$folio}", usuario: $usuario,
            );
            $primero ??= $piezas[0] ?? null;
        }

        return $primero;
    }

    /**
     * Lo que salió por la línea, agrupado por artículo: un grupo por la línea normal o uno por componente de paquete
     * (`venta:{id}:linea:{linea}:componente:{componente}`), con sus piezas por ubicación y lote (`…:p{n}`), las unidades
     * que salieron por pieza vendida y el almacén de la salida (o el predeterminado si la línea no tuvo salida).
     *
     * @return list<array{articulo: ArticuloInventario, almacen: Almacen, factor: string, sufijo: string, piezas: list<MovimientoInventario>}>
     *
     * @throws ValidationException
     */
    private function grupos(LineaVenta $linea): array
    {
        if ($linea->variante_producto_id === null) {
            return [];
        }

        $prefijo = "venta:{$linea->venta_id}:linea:{$linea->id}";
        $salidas = MovimientoInventario::query()
            ->where('tipo', TipoMovimientoInventario::SalidaVenta)
            ->where(fn ($consulta) => $consulta->where('clave_idempotencia', $prefijo)
                ->orWhere('clave_idempotencia', 'like', "{$prefijo}:p%")
                ->orWhere('clave_idempotencia', 'like', "{$prefijo}:componente:%"))
            ->orderBy('id')
            ->get();
        $vendida = Decimal::normalizar($linea->cantidad);
        $grupos = [];

        foreach ($salidas->groupBy(fn (MovimientoInventario $salida): string => (string) preg_replace('/:p\d+$/', '', (string) $salida->clave_idempotencia)) as $claveSalida => $piezas) {
            $salido = '0';

            foreach ($piezas as $pieza) {
                $salido = Decimal::sumar($salido, ltrim(Decimal::normalizar($pieza->cantidad), '-'));
            }

            /** @var MovimientoInventario $primera */
            $primera = $piezas->first();
            $grupos[] = [
                'articulo' => ArticuloInventario::query()->findOrFail($primera->articulo_inventario_id),
                'almacen' => Almacen::query()->findOrFail($primera->almacen_id),
                'factor' => Decimal::dividir($salido, $vendida),
                'sufijo' => $claveSalida === $prefijo ? '' : ':'.substr((string) $claveSalida, strlen($prefijo) + 1),
                'piezas' => array_values($piezas->all()),
            ];
        }

        if ($grupos !== []) {
            return $grupos;
        }

        $variante = VarianteProducto::query()->withTrashed()->with('articulo')->find($linea->variante_producto_id);

        if ($variante?->articulo === null) {
            return [];
        }

        $almacen = Almacen::query()->where('activo', true)->where('es_predeterminado', true)->first()
            ?? throw ValidationException::withMessages(['almacen_id' => 'No hay un almacén predeterminado activo para mover el inventario de posventa.']);

        return [['articulo' => $variante->articulo, 'almacen' => $almacen, 'factor' => '1', 'sufijo' => '', 'piezas' => []]];
    }

    private function cantidadParte(string $cantidad, string $factor): string
    {
        return Decimal::normalizar(Decimal::multiplicar(Decimal::normalizar($cantidad), $factor), Decimal::ESCALA_CANTIDAD);
    }
}
