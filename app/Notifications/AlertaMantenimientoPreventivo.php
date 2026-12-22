<?php

namespace App\Notifications;

use App\Models\AlertaMantenimiento;
use App\Models\Maquina;
use App\Notifications\Concerns\RespetaPreferencias;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de mantenimiento preventivo próximo o vencido. Canales según las preferencias del usuario.
 */
class AlertaMantenimientoPreventivo extends Notification
{
    use Queueable, RespetaPreferencias;

    public function __construct(public AlertaMantenimiento $alerta, public Maquina $maquina) {}

    public function tipoNotificacion(): string
    {
        return 'mantenimiento_preventivo';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Mantenimiento preventivo: {$this->maquina->nombre}")
            ->line($this->alerta->mensaje)
            ->action('Ver máquina', route('admin.maquinaria.maquinas.show', $this->maquina));
    }

    /**
     * @return array{tipo: string, titulo: string, mensaje: string, maquina_id: int, alerta_mantenimiento_id: int}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => 'mantenimiento_preventivo',
            'titulo' => 'Mantenimiento preventivo',
            'mensaje' => $this->alerta->mensaje,
            'maquina_id' => $this->maquina->id,
            'alerta_mantenimiento_id' => $this->alerta->id,
        ];
    }
}
