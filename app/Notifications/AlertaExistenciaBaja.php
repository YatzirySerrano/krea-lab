<?php

namespace App\Notifications;

use App\Models\ArticuloInventario;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Alerta interna de inventario bajo. Canal `database`; el correo se habilitará con las preferencias de notificación.
 */
class AlertaExistenciaBaja extends Notification
{
    use Queueable;

    public function __construct(public ArticuloInventario $articulo, public string $existenciaTotal) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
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
