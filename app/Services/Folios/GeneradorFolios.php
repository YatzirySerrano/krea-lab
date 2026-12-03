<?php

namespace App\Services\Folios;

use App\Models\SecuenciaFolio;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Genera folios consecutivos sin huecos por concurrencia (bloqueo de fila dentro de la transacción del llamador).
 */
class GeneradorFolios
{
    public function siguiente(string $clave): string
    {
        return DB::transaction(function () use ($clave): string {
            $secuencia = SecuenciaFolio::query()->where('clave', $clave)->lockForUpdate()->first();

            if ($secuencia === null) {
                throw new InvalidArgumentException("No existe la serie de folios «{$clave}». Configúrala en el ERP.");
            }

            $numero = $secuencia->siguiente_numero;
            $secuencia->forceFill(['siguiente_numero' => $numero + 1])->saveQuietly();

            return $secuencia->prefijo.str_pad((string) $numero, $secuencia->longitud, '0', STR_PAD_LEFT);
        });
    }
}
