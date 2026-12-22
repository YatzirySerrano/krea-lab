<?php

namespace App\Actions\Inventario;

use App\Models\Almacen;
use App\Models\ConteoFisico;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompra;
use App\Models\SolicitudCompra;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición y baja de almacenes. Solo hay un almacén predeterminado; marcar uno desmarca los demás
 * en la misma transacción. Un almacén con existencias, movimientos o compras se desactiva en lugar de eliminarse.
 */
class GestionarAlmacenes
{
    /**
     * @param  array{nombre: string, clave: string, direccion?: string|null, es_predeterminado?: bool, activo?: bool}  $datos
     */
    public function guardar(?Almacen $almacen, array $datos): Almacen
    {
        return DB::transaction(function () use ($almacen, $datos): Almacen {
            $almacen ??= new Almacen;
            $activo = $datos['activo'] ?? true;
            $predeterminado = ($datos['es_predeterminado'] ?? false) || ! Almacen::query()->whereKeyNot($almacen->getKey() ?? 0)->exists();

            if ($almacen->exists && $almacen->es_predeterminado && ! $predeterminado) {
                throw ValidationException::withMessages([
                    'es_predeterminado' => 'Para cambiar el almacén predeterminado, marca otro almacén como predeterminado.',
                ]);
            }

            if ($predeterminado && ! $activo) {
                throw ValidationException::withMessages(['activo' => 'El almacén predeterminado debe estar activo.']);
            }

            if ($predeterminado) {
                Almacen::query()
                    ->where('es_predeterminado', true)
                    ->whereKeyNot($almacen->getKey() ?? 0)
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (Almacen $otro) => $otro->update(['es_predeterminado' => false]));
            }

            $almacen->fill([
                'nombre' => $datos['nombre'],
                'clave' => $datos['clave'],
                'direccion' => $datos['direccion'] ?? null,
                'es_predeterminado' => $predeterminado,
                'activo' => $activo,
            ])->save();

            return $almacen;
        });
    }

    /**
     * Elimina el almacén si nunca se usó; si tiene existencias, movimientos o compras, lo desactiva.
     *
     * @return bool `true` si se eliminó, `false` si se desactivó.
     */
    public function eliminar(Almacen $almacen): bool
    {
        if ($almacen->es_predeterminado) {
            throw ValidationException::withMessages([
                'almacen' => 'No puedes eliminar ni desactivar el almacén predeterminado; marca otro como predeterminado primero.',
            ]);
        }

        return DB::transaction(function () use ($almacen): bool {
            $enUso = $almacen->movimientos()->exists()
                || $almacen->existencias()->where('cantidad', '!=', 0)->exists()
                || OrdenCompra::query()->where('almacen_id', $almacen->id)->exists()
                || RecepcionCompra::query()->where('almacen_id', $almacen->id)->exists()
                || ConteoFisico::query()->where('almacen_id', $almacen->id)->exists()
                || SolicitudCompra::query()->where('almacen_id', $almacen->id)->exists()
                || $almacen->ubicaciones()->whereHas('movimientos')->exists();

            if ($enUso) {
                $almacen->update(['activo' => false]);

                return false;
            }

            $almacen->existencias()->delete();
            $almacen->ubicaciones()->delete();
            $almacen->delete();

            return true;
        });
    }
}
