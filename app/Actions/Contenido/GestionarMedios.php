<?php

namespace App\Actions\Contenido;

use App\Enums\TipoMultimedia;
use App\Models\ArchivoMedio;
use App\Models\EscenaProceso;
use App\Models\LineaNegocio;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use App\Models\User;
use App\Services\Contenido\ProcesadorImagenes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Biblioteca de medios: alta con optimización, edición de metadatos y eliminación solo si no está en uso.
 */
class GestionarMedios
{
    public const string DIRECTORIO = 'contenido/medios';

    public function __construct(private readonly ProcesadorImagenes $imagenes) {}

    /**
     * `$autor` es null solo en la carga inicial desde consola (`krea:publicar-contenido-inicial`).
     *
     * @param  array{texto_alternativo: string|null, es_decorativa: bool, foco_x: int, foco_y: int, credito: string|null, licencia: string|null}  $metadatos
     */
    public function subir(UploadedFile $archivo, ?UploadedFile $poster, array $metadatos, ?User $autor): ArchivoMedio
    {
        $carpeta = self::DIRECTORIO.'/'.Str::uuid()->toString();
        $esVideo = str_starts_with((string) $archivo->getMimeType(), 'video/');

        try {
            if ($esVideo) {
                $ruta = (string) $archivo->storeAs($carpeta, 'video.'.strtolower($archivo->getClientOriginalExtension() ?: 'mp4'), 'public');
                $procesadoPoster = $poster !== null ? $this->imagenes->procesar($poster, $carpeta.'/poster') : null;
                $datos = [
                    'ruta' => $ruta,
                    'ruta_original' => null,
                    'variantes' => null,
                    'ruta_poster' => $procesadoPoster['ruta'] ?? null,
                    'ancho' => $procesadoPoster['ancho'] ?? null,
                    'alto' => $procesadoPoster['alto'] ?? null,
                ];
            } else {
                $procesado = $this->imagenes->procesar($archivo, $carpeta);
                $datos = [...$procesado, 'ruta_poster' => null];
            }

            $medio = new ArchivoMedio;
            $medio->forceFill([
                ...$datos,
                'tipo' => $esVideo ? TipoMultimedia::Video : TipoMultimedia::Imagen,
                'nombre_original' => Str::limit($archivo->getClientOriginalName(), 250, ''),
                'mime' => (string) $archivo->getMimeType(),
                'tamano_bytes' => (int) $archivo->getSize(),
                'subido_por' => $autor?->id,
            ]);
            $medio->fill($metadatos);
            $medio->save();

            return $medio;
        } catch (\Throwable $error) {
            Storage::disk('public')->deleteDirectory($carpeta);
            Storage::disk('local')->deleteDirectory($carpeta);

            throw $error;
        }
    }

    /**
     * @param  array{texto_alternativo: string|null, es_decorativa: bool, foco_x: int, foco_y: int, credito: string|null, licencia: string|null}  $metadatos
     */
    public function actualizar(ArchivoMedio $medio, array $metadatos): void
    {
        $medio->fill($metadatos)->save();
    }

    /**
     * Lugares donde se usa el archivo (borradores, versiones publicadas, líneas, escenas y SEO).
     *
     * @return list<string>
     */
    public function usos(ArchivoMedio $medio): array
    {
        $usos = [];

        foreach (LineaNegocio::query()->where('archivo_medio_id', $medio->id)->pluck('titulo') as $titulo) {
            $usos[] = "Línea de negocio «{$titulo}»";
        }

        foreach (EscenaProceso::query()->where('archivo_medio_id', $medio->id)->pluck('palabra') as $palabra) {
            $usos[] = "Escena del proceso «{$palabra}»";
        }

        foreach (PaginaContenido::query()->where('seo_imagen_id', $medio->id)->pluck('titulo') as $titulo) {
            $usos[] = "Imagen SEO de «{$titulo}»";
        }

        $usaMedio = fn (array $datos): bool => ($datos['medio_id'] ?? null) === $medio->id
            || ($datos['medio_respaldo_id'] ?? null) === $medio->id
            || in_array($medio->id, array_column(is_array($datos['imagenes'] ?? null) ? $datos['imagenes'] : [], 'medio_id'), true);

        SeccionContenido::query()->with('pagina:id,titulo')->whereIn('tipo', ['hero', 'manifiesto', 'texto_medio', 'galeria', 'personalizacion'])->each(function (SeccionContenido $seccion) use (&$usos, $usaMedio): void {
            if ($usaMedio($seccion->datos)) {
                $usos[] = "Sección de «{$seccion->pagina?->titulo}» (borrador)";
            }
        });

        PaginaContenido::query()->whereNotNull('contenido_publicado')->each(function (PaginaContenido $pagina) use (&$usos, $usaMedio): void {
            foreach ($pagina->contenido_publicado ?? [] as $seccion) {
                if ($usaMedio($seccion['datos'])) {
                    $usos[] = "Versión publicada de «{$pagina->titulo}»";

                    return;
                }
            }
        });

        return array_values(array_unique($usos));
    }

    public function eliminar(ArchivoMedio $medio): void
    {
        $usos = $this->usos($medio);

        if ($usos !== []) {
            throw ValidationException::withMessages(['medio' => 'El archivo está en uso: '.implode('; ', array_slice($usos, 0, 5)).'.']);
        }

        $carpeta = dirname($medio->ruta);

        DB::transaction(fn () => $medio->delete());

        if (str_starts_with($carpeta, self::DIRECTORIO.'/')) {
            Storage::disk('public')->deleteDirectory($carpeta);
            Storage::disk('local')->deleteDirectory($carpeta);
        }
    }
}
