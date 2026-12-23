<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al correo **anterior** de una cuenta cuando un administrador cambia su correo. Permite al titular detectar
 * un cambio no autorizado (el correo nuevo podría usarse para restablecer la contraseña). El correo nuevo va
 * enmascarado.
 */
class CorreoCuentaCambiado extends Notification
{
    use Queueable;

    public function __construct(public string $correoNuevoEnmascarado) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Cambió el correo de tu cuenta')
            ->greeting('Hola')
            ->line("Un administrador cambió el correo de acceso de tu cuenta a {$this->correoNuevoEnmascarado}.")
            ->line('El nuevo correo debe verificarse antes de usarse. Si no reconoces este cambio, comunícate de inmediato con el administrador del sistema.');
    }
}
