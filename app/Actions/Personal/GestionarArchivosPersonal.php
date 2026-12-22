<?php

namespace App\Actions\Personal;

use App\Enums\TipoDocumentoEmpleado;
use App\Models\ContratoEmpleado;
use App\Models\DocumentoEmpleado;
use App\Models\Empleado;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Archivos del expediente y de contratos en el disco privado `local` (`storage/app/private/personal/…`).
 *
 * El nombre en disco es aleatorio; el nombre original se sanea y solo se usa al descargar.
 * Toda descarga se registra en la bitácora.
 */
class GestionarArchivosPersonal
{
    public const string DISCO = DocumentoEmpleado::DISCO;

    /**
     * Extensiones aceptadas (se valida además el tipo MIME real del contenido).
     *
     * @var list<string>
     */
    public const array EXTENSIONES = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public const int TAMANO_MAXIMO_KB = 10 * 1024;

    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function subirDocumento(Empleado $empleado, UploadedFile $archivo, TipoDocumentoEmpleado $tipo, string $titulo, ?string $notas, User $actor): DocumentoEmpleado
    {
        $ruta = $this->guardar($archivo, "personal/empleados/{$empleado->id}/documentos");

        try {
            return DocumentoEmpleado::query()->create([
                'empleado_id' => $empleado->id,
                'tipo' => $tipo,
                'titulo' => $titulo,
                'ruta' => $ruta,
                'nombre_original' => self::sanearNombre($archivo->getClientOriginalName()),
                'tipo_mime' => (string) $archivo->getMimeType(),
                'tamano_bytes' => (int) $archivo->getSize(),
                'notas' => $notas,
                'subido_por' => $actor->id,
            ]);
        } catch (\Throwable $error) {
            Storage::disk(self::DISCO)->delete($ruta);

            throw $error;
        }
    }

    /**
     * Retira el documento del expediente (borrado lógico). El archivo se conserva para trazabilidad.
     */
    public function retirarDocumento(DocumentoEmpleado $documento): void
    {
        $documento->delete();
    }

    /**
     * Adjunta o reemplaza el archivo del contrato. El archivo reemplazado se conserva en disco (trazabilidad).
     */
    public function adjuntarContrato(ContratoEmpleado $contrato, UploadedFile $archivo): void
    {
        $ruta = $this->guardar($archivo, "personal/empleados/{$contrato->empleado_id}/contratos");

        try {
            DB::transaction(function () use ($contrato, $archivo, $ruta): void {
                $contrato->forceFill([
                    'archivo_ruta' => $ruta,
                    'archivo_nombre_original' => self::sanearNombre($archivo->getClientOriginalName()),
                    'archivo_tipo_mime' => (string) $archivo->getMimeType(),
                    'archivo_tamano_bytes' => (int) $archivo->getSize(),
                ])->save();
            });
        } catch (\Throwable $error) {
            Storage::disk(self::DISCO)->delete($ruta);

            throw $error;
        }
    }

    public function descargarDocumento(DocumentoEmpleado $documento): StreamedResponse
    {
        $this->auditoria->registrar(
            accion: 'descargar_documento',
            modulo: 'personal',
            entidad: $documento,
            descripcion: "Descarga de «{$documento->titulo}» del empleado #{$documento->empleado_id}",
            contexto: ['empleado_id' => $documento->empleado_id, 'tipo' => $documento->tipo->value],
        );

        return $this->respuesta($documento->ruta, $documento->nombre_original, $documento->tipo_mime);
    }

    public function descargarContrato(ContratoEmpleado $contrato): StreamedResponse
    {
        if ($contrato->archivo_ruta === null) {
            abort(404);
        }

        $this->auditoria->registrar(
            accion: 'descargar_contrato',
            modulo: 'personal',
            entidad: $contrato,
            descripcion: "Descarga del contrato #{$contrato->id} del empleado #{$contrato->empleado_id}",
            contexto: ['empleado_id' => $contrato->empleado_id],
        );

        return $this->respuesta($contrato->archivo_ruta, (string) $contrato->archivo_nombre_original, $contrato->archivo_tipo_mime);
    }

    /**
     * Deja solo letras, dígitos, espacios, guion, guion bajo y punto; sin rutas ni caracteres de control.
     */
    public static function sanearNombre(string $nombre): string
    {
        $nombre = basename(str_replace('\\', '/', $nombre));
        $extension = Str::lower(pathinfo($nombre, PATHINFO_EXTENSION));
        $base = pathinfo($nombre, PATHINFO_FILENAME);
        $base = (string) preg_replace('/[^\pL\pN _.-]+/u', '', $base);
        $base = trim((string) preg_replace('/\s+/', ' ', $base), ' .-_');
        $base = Str::limit($base !== '' ? $base : 'archivo', 150, '');
        $extension = (string) preg_replace('/[^a-z0-9]/', '', $extension);

        return $extension === '' ? $base : "{$base}.{$extension}";
    }

    private function guardar(UploadedFile $archivo, string $directorio): string
    {
        $ruta = $archivo->store($directorio, self::DISCO);

        if (! is_string($ruta)) {
            throw ValidationException::withMessages(['archivo' => 'No fue posible guardar el archivo.']);
        }

        return $ruta;
    }

    private function respuesta(string $ruta, string $nombre, ?string $mime): StreamedResponse
    {
        $disco = Storage::disk(self::DISCO);

        if (! $disco->exists($ruta)) {
            abort(404, 'El archivo ya no está disponible.');
        }

        return $disco->download($ruta, $nombre, [
            'Content-Type' => $mime ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
