<?php

namespace App\Actions\Comercial;

use App\Models\EventoPedido;
use App\Models\Pedido;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Agrega un evento inmutable a la línea temporal del pedido.
 */
class RegistrarEventoPedido
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(
        Pedido $pedido,
        string $tipo,
        string $descripcion,
        ?User $usuario = null,
        ?string $dimension = null,
        ?string $estadoAnterior = null,
        ?string $estadoNuevo = null,
        array $datos = [],
    ): EventoPedido {
        return EventoPedido::query()->forceCreate([
            'pedido_id' => $pedido->id,
            'tipo' => $tipo,
            'dimension' => $dimension,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estadoNuevo,
            'descripcion' => mb_substr($descripcion, 0, 500),
            'datos' => $datos === [] ? null : $datos,
            'usuario_id' => $usuario?->id,
            'ocurrio_en' => CarbonImmutable::now(),
        ]);
    }
}
