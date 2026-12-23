<?php

namespace App\Actions\Tienda;

use App\Actions\Comercial\GestionarClientes;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Cliente ligado a la cuenta (`clientes.usuario_id` único). El registro público ya lo crea; para cuentas anteriores
 * o creadas por otra vía se crea aquí la primera vez que compran. Todo el portal filtra por este cliente.
 */
class ClienteDeUsuario
{
    public function __construct(private readonly GestionarClientes $clientes) {}

    public function obtener(User $usuario): ?Cliente
    {
        return Cliente::query()->where('usuario_id', $usuario->id)->first();
    }

    public function obtenerOCrear(User $usuario): Cliente
    {
        $existente = $this->obtener($usuario);

        if ($existente !== null) {
            return $existente;
        }

        try {
            return $this->clientes->crearDesdeUsuario($usuario);
        } catch (UniqueConstraintViolationException) {
            return Cliente::query()->where('usuario_id', $usuario->id)->firstOrFail();
        }
    }
}
