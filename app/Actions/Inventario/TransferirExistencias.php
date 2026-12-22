<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Support\Facades\DB;

/**
 * Transferencia idempotente entre almacenes (o entre ubicaciones de un mismo almacén) capturada desde el ERP.
 *
 * Usa `ServicioInventario::registrar` (único escritor de existencias) con una clave de idempotencia derivada
 * de la clave del formulario, y la misma clave como `grupo`, de modo que un doble envío no duplica la
 * transferencia. `ServicioInventario::transferir` no admite clave de idempotencia; por eso no se usa aquí.
 * El lote, si el artículo lo controla, sale y entra igual.
 */
class TransferirExistencias
{
    public function __construct(private readonly ServicioInventario $inventario) {}

    /**
     * @return array{salida: MovimientoInventario, entrada: MovimientoInventario}
     */
    public function ejecutar(
        ArticuloInventario $articulo,
        Almacen $origen,
        Almacen $destino,
        string $cantidad,
        string $claveIdempotencia,
        ?User $usuario,
        ?string $motivo = null,
        ?UbicacionAlmacen $ubicacionOrigen = null,
        ?UbicacionAlmacen $ubicacionDestino = null,
        ?LoteInventario $lote = null,
    ): array {
        $this->inventario->validarOrigenDistintoDeDestino($origen, $destino, $ubicacionOrigen, $ubicacionDestino);

        return DB::transaction(fn (): array => [
            'salida' => $this->inventario->registrar(
                $articulo, $origen, TipoMovimientoInventario::TransferenciaSalida, $cantidad,
                motivo: $motivo, claveIdempotencia: "transferencia:{$claveIdempotencia}:salida", grupo: $claveIdempotencia, usuario: $usuario,
                ubicacion: $ubicacionOrigen, lote: $lote,
            ),
            'entrada' => $this->inventario->registrar(
                $articulo, $destino, TipoMovimientoInventario::TransferenciaEntrada, $cantidad,
                motivo: $motivo, claveIdempotencia: "transferencia:{$claveIdempotencia}:entrada", grupo: $claveIdempotencia, usuario: $usuario,
                ubicacion: $ubicacionDestino, lote: $lote,
            ),
        ]);
    }
}
