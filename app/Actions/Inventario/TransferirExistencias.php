<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\MovimientoInventario;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transferencia idempotente entre almacenes capturada desde el ERP.
 *
 * Usa `ServicioInventario::registrar` (único escritor de existencias) con una clave de idempotencia derivada
 * de la clave del formulario, y la misma clave como `grupo`, de modo que un doble envío no duplica la
 * transferencia. `ServicioInventario::transferir` no admite clave de idempotencia; por eso no se usa aquí.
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
    ): array {
        if ($origen->is($destino)) {
            throw ValidationException::withMessages(['almacen_destino_id' => 'El almacén destino debe ser distinto del origen.']);
        }

        return DB::transaction(fn (): array => [
            'salida' => $this->inventario->registrar(
                $articulo, $origen, TipoMovimientoInventario::TransferenciaSalida, $cantidad,
                motivo: $motivo, claveIdempotencia: "transferencia:{$claveIdempotencia}:salida", grupo: $claveIdempotencia, usuario: $usuario,
            ),
            'entrada' => $this->inventario->registrar(
                $articulo, $destino, TipoMovimientoInventario::TransferenciaEntrada, $cantidad,
                motivo: $motivo, claveIdempotencia: "transferencia:{$claveIdempotencia}:entrada", grupo: $claveIdempotencia, usuario: $usuario,
            ),
        ]);
    }
}
