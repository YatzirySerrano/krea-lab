<?php

namespace App\Services\Contenido;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Genera variantes WebP de una imagen con la extensión GD.
 *
 * - Anchos: 480, 960, 1440 y 1920 px (solo los menores que el original) más el ancho original (máx. 2560).
 * - Las variantes se recodifican, por lo que no conservan metadatos EXIF (ubicación GPS, cámara…).
 * - Se respeta la orientación EXIF de las fotografías JPEG cuando la extensión `exif` está disponible.
 * - El original se guarda en el disco privado `local`, nunca en el público.
 * - Si el servidor no tiene soporte WebP en GD, se publica el original tal cual y no se generan variantes.
 */
class ProcesadorImagenes
{
    /** @var list<int> */
    public const array ANCHOS = [480, 960, 1440, 1920];

    public const int ANCHO_MAXIMO = 2560;

    public const int CALIDAD_WEBP = 82;

    /** Límite de píxeles para no agotar la memoria al decodificar (≈ 36 MP). */
    public const int PIXELES_MAXIMOS = 36_000_000;

    public static function soportaWebp(): bool
    {
        return function_exists('imagewebp') && function_exists('gd_info') && (gd_info()['WebP Support'] ?? false) === true;
    }

    /**
     * @return array{ruta: string, ruta_original: string|null, variantes: list<array{ancho: int, ruta: string}>|null, ancho: int, alto: int}
     */
    public function procesar(UploadedFile $archivo, string $carpeta): array
    {
        $dimensiones = @getimagesize((string) $archivo->getRealPath());

        if ($dimensiones === false || $dimensiones[0] < 1 || $dimensiones[1] < 1) {
            throw ValidationException::withMessages(['archivo' => 'No fue posible leer la imagen.']);
        }

        if ($dimensiones[0] * $dimensiones[1] > self::PIXELES_MAXIMOS) {
            throw ValidationException::withMessages(['archivo' => 'La imagen es demasiado grande; redúcela a menos de 36 megapíxeles.']);
        }

        $extension = strtolower($archivo->getClientOriginalExtension() ?: 'jpg');

        if (! self::soportaWebp()) {
            $ruta = (string) $archivo->storeAs($carpeta, 'original.'.$extension, 'public');

            return ['ruta' => $ruta, 'ruta_original' => null, 'variantes' => null, 'ancho' => $dimensiones[0], 'alto' => $dimensiones[1]];
        }

        $limiteAnterior = (string) ini_get('memory_limit');
        @ini_set('memory_limit', '512M');

        try {
            $imagen = @imagecreatefromstring((string) file_get_contents((string) $archivo->getRealPath()));

            if (! $imagen instanceof GdImage) {
                throw ValidationException::withMessages(['archivo' => 'No fue posible procesar la imagen.']);
            }

            $imagen = $this->orientar($imagen, $archivo, $dimensiones[2]);
            $ancho = imagesx($imagen);
            $alto = imagesy($imagen);

            $anchos = array_values(array_filter(self::ANCHOS, fn (int $candidato): bool => $candidato < min($ancho, self::ANCHO_MAXIMO)));
            $anchos[] = min($ancho, self::ANCHO_MAXIMO);

            $variantes = [];
            $disco = Storage::disk('public');

            foreach (array_unique($anchos) as $anchoVariante) {
                $redimensionada = $anchoVariante === $ancho ? $imagen : imagescale($imagen, $anchoVariante, -1, IMG_BILINEAR_FIXED);

                if (! $redimensionada instanceof GdImage) {
                    throw ValidationException::withMessages(['archivo' => 'No fue posible generar las versiones optimizadas.']);
                }

                imagealphablending($redimensionada, false);
                imagesavealpha($redimensionada, true);

                ob_start();
                imagewebp($redimensionada, null, self::CALIDAD_WEBP);
                $contenido = (string) ob_get_clean();

                $ruta = "{$carpeta}/{$anchoVariante}.webp";
                $disco->put($ruta, $contenido);
                $variantes[] = ['ancho' => $anchoVariante, 'ruta' => $ruta];
            }

            $altoFinal = (int) round($alto * (end($variantes)['ancho'] / $ancho));
            $original = $archivo->storeAs($carpeta, 'original.'.$extension, 'local');

            return [
                'ruta' => end($variantes)['ruta'],
                'ruta_original' => $original === false ? null : $original,
                'variantes' => $variantes,
                'ancho' => end($variantes)['ancho'],
                'alto' => max(1, $altoFinal),
            ];
        } finally {
            @ini_set('memory_limit', $limiteAnterior);
        }
    }

    private function orientar(GdImage $imagen, UploadedFile $archivo, int $tipo): GdImage
    {
        if ($tipo !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data((string) $archivo->getRealPath());
        $orientacion = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotada = match ($orientacion) {
            3 => imagerotate($imagen, 180, 0),
            6 => imagerotate($imagen, -90, 0),
            8 => imagerotate($imagen, 90, 0),
            default => $imagen,
        };

        return $rotada instanceof GdImage ? $rotada : $imagen;
    }
}
