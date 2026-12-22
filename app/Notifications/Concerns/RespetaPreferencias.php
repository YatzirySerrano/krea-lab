<?php

namespace App\Notifications\Concerns;

use App\Models\PreferenciaNotificacion;
use App\Models\User;
use App\Support\Notificaciones\TiposNotificacion;

/**
 * Resuelve los canales de una notificación según las preferencias del destinatario y el catálogo de tipos.
 */
trait RespetaPreferencias
{
    abstract public function tipoNotificacion(): string;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $definicion = TiposNotificacion::todos()[$this->tipoNotificacion()] ?? null;

        if ($definicion === null) {
            return [TiposNotificacion::CANAL_SISTEMA];
        }

        if (! $notifiable instanceof User) {
            return $definicion['predeterminados'];
        }

        $elegidas = PreferenciaNotificacion::query()
            ->where('usuario_id', $notifiable->id)
            ->where('tipo', $this->tipoNotificacion())
            ->pluck('activo', 'canal');

        return array_values(array_filter(
            $definicion['canales'],
            fn (string $canal): bool => (bool) ($elegidas[$canal] ?? in_array($canal, $definicion['predeterminados'], true))
                && ($canal !== TiposNotificacion::CANAL_CORREO || $notifiable->email_verified_at !== null),
        ));
    }
}
