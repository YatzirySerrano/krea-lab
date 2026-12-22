<?php

namespace App\Actions\Inventario;

use App\Enums\TipoUbicacionAlmacen;
use App\Models\Almacen;
use App\Models\ConteoFisico;
use App\Models\LineaConteoFisico;
use App\Models\UbicacionAlmacen;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ubicaciones internas de un almacén. El código es único dentro del almacén. Una ubicación con existencias
 * no puede desactivarse (primero se transfiere su contenido); con historia se desactiva en lugar de eliminarse.
 */
class GestionarUbicaciones
{
    /**
     * @param  array{codigo: string, nombre: string, tipo: TipoUbicacionAlmacen, activo?: bool}  $datos
     */
    public function guardar(Almacen $almacen, ?UbicacionAlmacen $ubicacion, array $datos): UbicacionAlmacen
    {
        return DB::transaction(function () use ($almacen, $ubicacion, $datos): UbicacionAlmacen {
            $ubicacion ??= new UbicacionAlmacen(['almacen_id' => $almacen->id]);
            $activo = $datos['activo'] ?? true;

            if ($ubicacion->exists && $ubicacion->activo && ! $activo && $this->tieneExistencias($ubicacion)) {
                throw ValidationException::withMessages([
                    'activo' => "La ubicación {$ubicacion->codigo} tiene existencias; transfiérelas antes de desactivarla.",
                ]);
            }

            $ubicacion->fill([
                'codigo' => $datos['codigo'],
                'nombre' => $datos['nombre'],
                'tipo' => $datos['tipo'],
                'activo' => $activo,
            ])->save();

            return $ubicacion;
        });
    }

    /**
     * Elimina la ubicación si nunca se usó; si tiene movimientos o conteos, la desactiva.
     *
     * @return bool `true` si se eliminó, `false` si se desactivó.
     */
    public function eliminar(UbicacionAlmacen $ubicacion): bool
    {
        return DB::transaction(function () use ($ubicacion): bool {
            if ($this->tieneExistencias($ubicacion)) {
                throw ValidationException::withMessages([
                    'ubicacion' => "La ubicación {$ubicacion->codigo} tiene existencias; transfiérelas antes de darla de baja.",
                ]);
            }

            $enUso = $ubicacion->movimientos()->exists()
                || ConteoFisico::query()->where('ubicacion_almacen_id', $ubicacion->id)->exists()
                || LineaConteoFisico::query()->where('ubicacion_almacen_id', $ubicacion->id)->exists();

            if ($enUso) {
                $ubicacion->update(['activo' => false]);

                return false;
            }

            $ubicacion->existencias()->delete();
            $ubicacion->delete();

            return true;
        });
    }

    private function tieneExistencias(UbicacionAlmacen $ubicacion): bool
    {
        return $ubicacion->existencias()->where('cantidad', '!=', 0)->exists();
    }
}
