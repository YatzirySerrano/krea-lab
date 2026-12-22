<?php

namespace App\Actions\Catalogo;

use App\Enums\TipoMultimedia;
use App\Models\MultimediaProducto;
use App\Models\Producto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Imágenes y videos de producto en el disco `public` (`catalogo/productos/{id}`) o videos externos permitidos.
 * Solo una imagen es la principal.
 */
class GestionarMultimedia
{
    /**
     * Dominios permitidos para videos externos (solo https).
     *
     * @var list<string>
     */
    public const array DOMINIOS_VIDEO = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    public static function esUrlVideoPermitida(string $url): bool
    {
        $partes = parse_url($url);

        return is_array($partes)
            && ($partes['scheme'] ?? null) === 'https'
            && in_array(strtolower($partes['host'] ?? ''), self::DOMINIOS_VIDEO, true)
            && ! isset($partes['user'])
            && ! isset($partes['port']);
    }

    public function agregarArchivo(Producto $producto, TipoMultimedia $tipo, UploadedFile $archivo, ?string $textoAlternativo): MultimediaProducto
    {
        $ruta = $archivo->store("catalogo/productos/{$producto->id}", 'public');

        if (! is_string($ruta)) {
            throw ValidationException::withMessages(['archivo' => 'No fue posible guardar el archivo.']);
        }

        try {
            return $this->crear($producto, $tipo, $ruta, null, $textoAlternativo);
        } catch (\Throwable $error) {
            Storage::disk('public')->delete($ruta);

            throw $error;
        }
    }

    public function agregarVideoExterno(Producto $producto, string $url, ?string $textoAlternativo): MultimediaProducto
    {
        if (! self::esUrlVideoPermitida($url)) {
            throw ValidationException::withMessages(['url_externa' => 'Solo se aceptan enlaces https de YouTube o Vimeo.']);
        }

        return $this->crear($producto, TipoMultimedia::Video, null, $url, $textoAlternativo);
    }

    public function actualizar(MultimediaProducto $multimedia, ?string $textoAlternativo, int $orden, bool $esPrincipal): void
    {
        if ($esPrincipal && $multimedia->tipo !== TipoMultimedia::Imagen) {
            throw ValidationException::withMessages(['es_principal' => 'Solo una imagen puede ser la principal.']);
        }

        DB::transaction(function () use ($multimedia, $textoAlternativo, $orden, $esPrincipal): void {
            if ($esPrincipal && ! $multimedia->es_principal) {
                $this->quitarPrincipal($multimedia->producto_id);
            }

            $multimedia->fill([
                'texto_alternativo' => $textoAlternativo,
                'orden' => $orden,
                // La principal solo cambia al elegir otra; no se puede quedar sin principal desmarcándola.
                'es_principal' => $esPrincipal || $multimedia->es_principal,
            ])->save();
        });
    }

    /**
     * Reordena toda la multimedia de un producto de forma determinista: recibe la lista completa de ids en el
     * orden deseado y reasigna `orden` = 0..n-1 bajo bloqueo de fila, aunque existieran valores repetidos.
     *
     * @param  list<int>  $idsEnOrden
     */
    public function reordenar(Producto $producto, array $idsEnOrden): void
    {
        DB::transaction(function () use ($producto, $idsEnOrden): void {
            $actuales = MultimediaProducto::query()
                ->where('producto_id', $producto->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $solicitados = array_values(array_unique($idsEnOrden));
            $esperados = $actuales->keys()->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $recibidos = collect($solicitados)->sort()->values()->all();

            if (count($solicitados) !== count($idsEnOrden) || $recibidos !== $esperados) {
                throw ValidationException::withMessages(['ids' => 'La lista debe contener exactamente la multimedia actual del producto, sin repetidos.']);
            }

            foreach ($solicitados as $posicion => $id) {
                $elemento = $actuales->get($id);

                if ($elemento instanceof MultimediaProducto && $elemento->orden !== $posicion) {
                    $elemento->update(['orden' => $posicion]);
                }
            }
        });
    }

    public function eliminar(MultimediaProducto $multimedia): void
    {
        DB::transaction(function () use ($multimedia): void {
            $multimedia->delete();

            if ($multimedia->es_principal) {
                MultimediaProducto::query()
                    ->where('producto_id', $multimedia->producto_id)
                    ->where('tipo', TipoMultimedia::Imagen)
                    ->orderBy('orden')->orderBy('id')
                    ->first()?->update(['es_principal' => true]);
            }
        });

        if ($multimedia->ruta !== null) {
            Storage::disk('public')->delete($multimedia->ruta);
        }
    }

    private function crear(Producto $producto, TipoMultimedia $tipo, ?string $ruta, ?string $url, ?string $textoAlternativo): MultimediaProducto
    {
        return DB::transaction(function () use ($producto, $tipo, $ruta, $url, $textoAlternativo): MultimediaProducto {
            $sinPrincipal = ! $producto->multimedia()->where('es_principal', true)->exists();

            return $producto->multimedia()->create([
                'tipo' => $tipo,
                'ruta' => $ruta,
                'url_externa' => $url,
                'texto_alternativo' => $textoAlternativo,
                'orden' => (int) $producto->multimedia()->max('orden') + 1,
                'es_principal' => $tipo === TipoMultimedia::Imagen && $sinPrincipal,
            ]);
        });
    }

    private function quitarPrincipal(int $productoId): void
    {
        MultimediaProducto::query()->where('producto_id', $productoId)->where('es_principal', true)->each(
            fn (MultimediaProducto $actual) => $actual->update(['es_principal' => false]),
        );
    }
}
