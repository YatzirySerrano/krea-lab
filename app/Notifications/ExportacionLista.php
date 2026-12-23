<?php

namespace App\Notifications;

use App\Notifications\Concerns\RespetaPreferencias;
use App\Support\Exportacion\ArchivosExportacion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de que una exportación en cola está lista. El enlace es firmado, temporal y solo funciona para el mismo
 * usuario (la descarga además verifica que el archivo esté en su carpeta). No incluye datos del reporte.
 *
 * Tipo `exportacion_lista`: mientras no esté en `TiposNotificacion`, llega solo al centro de notificaciones.
 */
class ExportacionLista extends Notification
{
    use Queueable, RespetaPreferencias;

    /**
     * @param  array<string, mixed>  $ficha
     */
    public function __construct(public array $ficha, public string $enlace) {}

    public function tipoNotificacion(): string
    {
        return 'exportacion_lista';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $datos = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($datos['titulo'])
            ->line($datos['mensaje'])
            ->action('Descargar', $this->enlace);
    }

    /**
     * @return array{tipo: string, titulo: string, mensaje: string, exportacion: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        $formato = strtoupper((string) $this->ficha['formato']);
        $horas = ArchivosExportacion::HORAS_VIGENCIA;

        return [
            'tipo' => $this->tipoNotificacion(),
            'titulo' => 'Exportación lista',
            'mensaje' => "«{$this->ficha['titulo']}» ({$formato}, {$this->ficha['filas']} filas) está lista. Descárgala desde Reportes › Exportaciones; el enlace vence en {$horas} horas.",
            'exportacion' => (string) $this->ficha['uuid'],
            'url' => $this->enlace,
        ];
    }
}
