<?php

namespace App\Actions\Posventa;

use App\Models\PoliticaGarantiaProducto;
use App\Models\PoliticaPosventa;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Políticas de posventa del ERP (fila única, auditada con `Auditable`) y vigencias de garantía por producto.
 * Cambiar una vigencia no altera garantías ya registradas.
 */
class GestionarPoliticasPosventa
{
    /**
     * @param  array{dias_ventana_devolucion: int|null, regla_personalizados: string|null, dias_garantia: int|null, dias_vigencia_cotizacion: int|null, politica_devoluciones: string|null, politica_garantias: string|null, condiciones_cotizacion: string|null}  $datos
     */
    public function guardar(array $datos, User $usuario): PoliticaPosventa
    {
        return DB::transaction(function () use ($datos, $usuario): PoliticaPosventa {
            $politica = PoliticaPosventa::query()->orderBy('id')->lockForUpdate()->first() ?? new PoliticaPosventa;
            $politica->fill($datos);
            $politica->forceFill(['actualizado_por' => $usuario->id])->save();

            return $politica;
        });
    }

    public function guardarProducto(Producto $producto, int $dias, ?string $cobertura, User $usuario): PoliticaGarantiaProducto
    {
        $politica = PoliticaGarantiaProducto::query()->firstOrNew(['producto_id' => $producto->id]);
        $politica->fill(['dias_vigencia' => $dias, 'cobertura' => $cobertura]);
        $politica->forceFill(['producto_id' => $producto->id, 'actualizado_por' => $usuario->id])->save();

        return $politica;
    }

    /**
     * El producto vuelve a la política general (la eliminación queda en la bitácora por `Auditable`).
     */
    public function retirarProducto(PoliticaGarantiaProducto $politica): void
    {
        $politica->delete();
    }
}
