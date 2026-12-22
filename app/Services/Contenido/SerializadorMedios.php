<?php

namespace App\Services\Contenido;

use App\Enums\TipoMultimedia;
use App\Models\ArchivoMedio;
use App\Models\MultimediaProducto;
use Illuminate\Support\Facades\Storage;

/**
 * Convierte archivos de la biblioteca y multimedia de productos al tipo `Medio` del contrato.
 *
 * @phpstan-type Medio array{tipo: 'imagen'|'video', url: string, srcset: string|null, ancho: int|null, alto: int|null, alt: string, poster: string|null, focal: array{x: int, y: int}, credito: string|null}
 */
class SerializadorMedios
{
    /** @var array<int, ArchivoMedio|null> */
    private array $cache = [];

    /**
     * Carga en una sola consulta los archivos que se van a serializar.
     *
     * @param  list<int>  $ids
     */
    public function precargar(array $ids): void
    {
        $pendientes = array_values(array_diff(array_unique($ids), array_keys($this->cache)));

        if ($pendientes === []) {
            return;
        }

        $encontrados = ArchivoMedio::query()->whereIn('id', $pendientes)->get()->keyBy('id');

        foreach ($pendientes as $id) {
            $this->cache[$id] = $encontrados->get($id);
        }
    }

    /**
     * @return Medio|null
     */
    public function porId(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $this->precargar([$id]);
        $archivo = $this->cache[$id] ?? null;

        return $archivo === null ? null : $this->desdeArchivo($archivo);
    }

    /**
     * @return Medio
     */
    public function desdeArchivo(ArchivoMedio $archivo): array
    {
        $disco = Storage::disk('public');
        $esImagen = $archivo->tipo === TipoMultimedia::Imagen;
        $variantes = $archivo->variantes ?? [];

        $srcset = $esImagen && $variantes !== []
            ? implode(', ', array_map(fn (array $variante): string => $disco->url($variante['ruta']).' '.$variante['ancho'].'w', $variantes))
            : null;

        $credito = implode(' · ', array_filter([$archivo->credito, $archivo->licencia], fn (?string $valor): bool => $valor !== null && $valor !== ''));

        return [
            'tipo' => $esImagen ? 'imagen' : 'video',
            'url' => $disco->url($archivo->ruta),
            'srcset' => $srcset,
            'ancho' => $archivo->ancho,
            'alto' => $archivo->alto,
            'alt' => $archivo->es_decorativa ? '' : (string) $archivo->texto_alternativo,
            'poster' => $archivo->ruta_poster !== null ? $disco->url($archivo->ruta_poster) : null,
            'focal' => ['x' => $archivo->foco_x, 'y' => $archivo->foco_y],
            'credito' => $credito === '' ? null : $credito,
        ];
    }

    /**
     * Multimedia de producto (subida en el catálogo). Los videos externos (YouTube/Vimeo) usan su URL.
     *
     * @return Medio
     */
    public function desdeMultimediaProducto(MultimediaProducto $multimedia, string $altRespaldo): array
    {
        $esImagen = $multimedia->tipo === TipoMultimedia::Imagen;
        $url = $multimedia->ruta !== null ? Storage::disk('public')->url($multimedia->ruta) : (string) $multimedia->url_externa;

        return [
            'tipo' => $esImagen ? 'imagen' : 'video',
            'url' => $url,
            'srcset' => null,
            'ancho' => null,
            'alto' => null,
            'alt' => $multimedia->texto_alternativo !== null && $multimedia->texto_alternativo !== '' ? $multimedia->texto_alternativo : $altRespaldo,
            'poster' => null,
            'focal' => ['x' => 50, 'y' => 50],
            'credito' => null,
        ];
    }

    /**
     * Imagen guardada como ruta simple en el disco público (categorías y colecciones del catálogo).
     *
     * @return Medio|null
     */
    public function desdeRutaPublica(?string $ruta, string $alt): ?array
    {
        if ($ruta === null || $ruta === '') {
            return null;
        }

        return [
            'tipo' => 'imagen',
            'url' => Storage::disk('public')->url($ruta),
            'srcset' => null,
            'ancho' => null,
            'alto' => null,
            'alt' => $alt,
            'poster' => null,
            'focal' => ['x' => 50, 'y' => 50],
            'credito' => null,
        ];
    }
}
