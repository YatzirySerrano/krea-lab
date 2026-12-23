<?php

namespace App\Actions\Posventa;

use App\Actions\Personal\GestionarArchivosPersonal;
use App\Models\Devolucion;
use App\Models\EvidenciaPosventa;
use App\Models\ReclamacionGarantia;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Evidencia fotográfica de devoluciones y reclamaciones en el disco privado `local`
 * (`storage/app/private/posventa/…`). Nombre en disco aleatorio, nombre original saneado; la descarga se autoriza en
 * el controlador y se registra en la bitácora.
 */
class GestionarEvidenciasPosventa
{
    public const string DISCO = EvidenciaPosventa::DISCO;

    /**
     * @var list<string>
     */
    public const array EXTENSIONES = ['jpg', 'jpeg', 'png', 'webp'];

    public const int TAMANO_MAXIMO_KB = 8 * 1024;

    public const int MAXIMO_POR_REGISTRO = 8;

    public function __construct(
        private readonly RegistradorAuditoria $auditoria,
        private readonly RegistrarEventoPosventa $eventos,
    ) {}

    /**
     * Reglas de validación para un arreglo de fotografías (`campo` y `campo.*`).
     *
     * @return array<string, list<string>>
     */
    public static function reglas(string $campo = 'fotos'): array
    {
        return [
            $campo => ['nullable', 'array', 'max:'.self::MAXIMO_POR_REGISTRO],
            "{$campo}.*" => ['file', 'image', 'mimes:'.implode(',', self::EXTENSIONES), 'max:'.self::TAMANO_MAXIMO_KB],
        ];
    }

    /**
     * @param  list<UploadedFile>  $archivos
     */
    public function adjuntar(Devolucion|ReclamacionGarantia $registro, array $archivos, ?User $usuario): void
    {
        if ($archivos === []) {
            return;
        }

        if ($registro->evidencias()->count() + count($archivos) > self::MAXIMO_POR_REGISTRO) {
            throw ValidationException::withMessages(['fotos' => 'Se admiten hasta '.self::MAXIMO_POR_REGISTRO.' fotografías por solicitud.']);
        }

        $directorio = 'posventa/'.($registro instanceof Devolucion ? 'devoluciones' : 'garantias')."/{$registro->id}";
        $guardadas = [];

        try {
            foreach ($archivos as $archivo) {
                $ruta = $archivo->store($directorio, self::DISCO);

                if (! is_string($ruta)) {
                    throw ValidationException::withMessages(['fotos' => 'No fue posible guardar la fotografía.']);
                }

                $guardadas[] = $ruta;
                EvidenciaPosventa::query()->forceCreate([
                    'evidenciable_type' => $registro->getMorphClass(),
                    'evidenciable_id' => $registro->id,
                    'ruta' => $ruta,
                    'nombre_original' => GestionarArchivosPersonal::sanearNombre($archivo->getClientOriginalName()),
                    'tipo_mime' => (string) $archivo->getMimeType(),
                    'tamano_bytes' => (int) $archivo->getSize(),
                    'subido_por' => $usuario?->id,
                ]);
            }
        } catch (\Throwable $error) {
            Storage::disk(self::DISCO)->delete($guardadas);

            throw $error;
        }

        $this->eventos->ejecutar($registro, 'evidencia', count($archivos) === 1 ? 'Se adjuntó una fotografía' : 'Se adjuntaron '.count($archivos).' fotografías', $usuario);
    }

    public function descargar(EvidenciaPosventa $evidencia, ?User $usuario): StreamedResponse
    {
        $disco = Storage::disk(self::DISCO);
        abort_unless($disco->exists($evidencia->ruta), 404, 'El archivo ya no está disponible.');

        $this->auditoria->registrar(
            accion: 'descargar_evidencia',
            modulo: 'posventa',
            entidad: $evidencia,
            descripcion: "Descarga de evidencia #{$evidencia->id}",
            contexto: ['registro' => $evidencia->evidenciable_type, 'registro_id' => $evidencia->evidenciable_id],
            usuario: $usuario,
        );

        return $disco->download($evidencia->ruta, $evidencia->nombre_original, [
            'Content-Type' => $evidencia->tipo_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
