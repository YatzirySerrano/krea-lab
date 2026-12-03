<?php

namespace App\Listeners;

use App\Events\ExistenciaBajoMinimo;
use App\Models\User;
use App\Notifications\AlertaExistenciaBaja;
use Illuminate\Support\Facades\Notification;

/**
 * Notifica a los usuarios activos que pueden consultar existencias.
 */
class NotificarExistenciaBaja
{
    public function handle(ExistenciaBajoMinimo $evento): void
    {
        $destinatarios = User::query()
            ->where('activo', true)
            ->get()
            ->filter(fn (User $usuario): bool => $usuario->can('inventario.existencias.consultar'));

        Notification::send($destinatarios, new AlertaExistenciaBaja($evento->articulo, $evento->existenciaTotal));
    }
}
