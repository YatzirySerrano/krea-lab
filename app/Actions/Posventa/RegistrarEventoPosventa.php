<?php

namespace App\Actions\Posventa;

use App\Models\EventoPosventa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Agrega un evento inmutable a la línea de tiempo de una devolución, reclamación o cotización.
 */
class RegistrarEventoPosventa
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(
        Model $entidad,
        string $tipo,
        string $descripcion,
        ?User $usuario = null,
        ?string $estadoAnterior = null,
        ?string $estadoNuevo = null,
        bool $visibleCliente = true,
        array $datos = [],
        ?string $ip = null,
    ): EventoPosventa {
        return EventoPosventa::query()->forceCreate([
            'entidad_type' => $entidad->getMorphClass(),
            'entidad_id' => $entidad->getKey(),
            'tipo' => $tipo,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estadoNuevo,
            'descripcion' => mb_substr($descripcion, 0, 500),
            'visible_cliente' => $visibleCliente,
            'datos' => $datos === [] ? null : $datos,
            'usuario_id' => $usuario?->id,
            'ip' => $ip,
            'ocurrio_en' => CarbonImmutable::now(),
        ]);
    }
}
