<?php

namespace App\Actions\Comercial;

use App\Enums\TipoPersona;
use App\Models\Cliente;
use App\Models\DireccionCliente;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Alta y edición de clientes y sus direcciones. El registro público crea el cliente ligado a la cuenta
 * (`crearDesdeUsuario`); un cliente también puede existir sin cuenta (punto de venta, invitado).
 * La auditoría la registra el trait `Auditable` del modelo.
 *
 * No se liga automáticamente un cliente sin cuenta a un registro nuevo por coincidencia de correo: hacerlo antes de
 * verificar la propiedad del correo expondría su historial. Esa vinculación queda para un flujo verificado.
 */
class GestionarClientes
{
    /**
     * @param  array<string, mixed>  $datos  Campos de `Cliente::$fillable`.
     */
    public function crear(array $datos, ?User $creador = null): Cliente
    {
        $cliente = new Cliente;
        $cliente->fill($datos + ['tipo_persona' => TipoPersona::Fisica, 'activo' => true]);
        $cliente->creado_por = $creador?->id;
        $cliente->save();

        return $cliente;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Cliente $cliente, array $datos): Cliente
    {
        $cliente->fill($datos)->save();

        return $cliente;
    }

    public function crearDesdeUsuario(User $usuario): Cliente
    {
        $cliente = new Cliente;
        $cliente->fill(['tipo_persona' => TipoPersona::Fisica, 'nombre' => $usuario->name, 'correo' => $usuario->email, 'activo' => true]);
        $cliente->usuario_id = $usuario->id;
        $cliente->save();

        return $cliente;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function guardarDireccion(Cliente $cliente, array $datos, ?DireccionCliente $direccion = null): DireccionCliente
    {
        return DB::transaction(function () use ($cliente, $datos, $direccion): DireccionCliente {
            $direccion ??= new DireccionCliente(['cliente_id' => $cliente->id]);
            $direccion->cliente_id = $cliente->id;
            $direccion->fill($datos)->save();

            if ($direccion->es_predeterminada) {
                $cliente->direcciones()->whereKeyNot($direccion->id)->update(['es_predeterminada' => false]);
            }

            return $direccion;
        });
    }
}
