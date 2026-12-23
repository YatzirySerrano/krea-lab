<?php

namespace App\Notifications;

use App\Models\Cotizacion;
use App\Support\Formato;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo con el enlace firmado de consulta pública de una cotización (sin inicio de sesión). El enlace vence con la
 * vigencia de la cotización. No lleva importes ni datos del cliente en el asunto.
 */
class CotizacionEnviada extends Notification
{
    use Queueable;

    public function __construct(public Cotizacion $cotizacion, public string $enlace) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $vigencia = $this->cotizacion->vigente_hasta->format('d/m/Y');

        return (new MailMessage)
            ->subject("Cotización {$this->cotizacion->folioVersion()}")
            ->greeting('Hola')
            ->line("Te compartimos la cotización «{$this->cotizacion->titulo}» ({$this->cotizacion->folioVersion()}).")
            ->line("Puedes consultarla, aceptarla o rechazarla con el siguiente enlace, vigente hasta el {$vigencia} (hora de ".Formato::zonaHoraria().').')
            ->action('Ver cotización', $this->enlace)
            ->line('Este documento no es un comprobante fiscal digital (CFDI).');
    }
}
