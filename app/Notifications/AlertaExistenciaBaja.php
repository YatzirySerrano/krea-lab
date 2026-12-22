<?php

namespace App\Notifications;

use App\Models\ArticuloInventario;
use App\Notifications\Concerns\RespetaPreferencias;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerta de inventario bajo. Canales según las preferencias del usuario (centro de notificaciones por omisión).
 */
class AlertaExistenciaBaja extends Notification
{
    use Queueable, RespetaPreferencias;

    public function __construct(public ArticuloInventario $articulo, public string $existenciaTotal) {}

    public function tipoNotificacion(): string
    {
        return 'inventario_bajo';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $datos = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($datos['titulo'])
            ->line($datos['mensaje'])
            ->action('Ver existencias', route('admin.inventario.existencias.index'));
    }

    /**
     * @return array{tipo: string, titulo: string, mensaje: string, articulo_inventario_id: int}
     */
    public function toArray(object $notifiable): array
    {
        $nombre = $this->articulo->material->nombre
            ?? $this->articulo->variante->producto->nombre
            ?? "Artículo #{$this->articulo->id}";

        return [
            'tipo' => 'inventario_bajo',
            'titulo' => 'Inventario bajo',
            'mensaje' => "{$nombre}: quedan {$this->existenciaTotal} (mínimo {$this->articulo->stock_minimo}).",
            'articulo_inventario_id' => $this->articulo->id,
        ];
    }
}
