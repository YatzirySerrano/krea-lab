<?php

namespace App\Notifications;

use App\Models\AlertaMantenimiento;
use App\Models\Maquina;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Aviso interno de mantenimiento preventivo próximo o vencido. Canal `database`.
 */
class AlertaMantenimientoPreventivo extends Notification
{
    use Queueable;

    public function __construct(public AlertaMantenimiento $alerta, public Maquina $maquina) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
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
