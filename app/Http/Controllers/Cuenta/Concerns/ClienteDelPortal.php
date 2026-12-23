<?php

namespace App\Http\Controllers\Cuenta\Concerns;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Cliente ligado al usuario del portal. Toda consulta del portal se filtra por él: nunca por ids de la URL sin
 * verificar pertenencia (IDOR).
 */
trait ClienteDelPortal
{
    protected function clienteDe(Request $request): ?Cliente
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return Cliente::query()->where('usuario_id', $usuario->id)->first();
    }

    protected function clienteRequerido(Request $request): Cliente
    {
        $cliente = $this->clienteDe($request);
        abort_if($cliente === null, 404);

        return $cliente;
    }
}
