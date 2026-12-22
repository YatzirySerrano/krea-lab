<?php

namespace App\Services\Contenido;

use App\Services\Configuracion\ServicioConfiguracion;
use Illuminate\Support\Str;

/**
 * Construye `MetaSeo` del contrato y los datos estructurados JSON-LD.
 *
 * Solo usa datos reales y configurados: nunca reseñas, calificaciones ni datos inventados.
 * El JSON-LD se serializa con `JSON_HEX_TAG` para que no pueda cerrar la etiqueta `<script>` que lo contiene.
 *
 * @phpstan-type MetaSeo array{titulo: string, descripcion: string|null, canonica: string, imagen: string|null, indexable: bool, datosEstructurados: list<string>}
 * @phpstan-type Miga array{nombre: string, url: string}
 */
class ConstructorSeo
{
    public function __construct(private readonly ServicioConfiguracion $configuracion) {}

    /**
     * @param  list<array<string, mixed>>  $datosEstructurados  Objetos JSON-LD (se agrega Organization).
     * @return MetaSeo
     */
    public function meta(
        ?string $titulo,
        ?string $descripcion,
        ?string $canonica = null,
        ?string $imagen = null,
        bool $indexable = true,
        array $datosEstructurados = [],
    ): array {
        $seo = $this->configuracion->grupo('seo');
        $descripcion = $descripcion !== null && trim($descripcion) !== '' ? $descripcion : $seo['descripcion_predeterminada'];

        return [
            'titulo' => $titulo !== null && trim($titulo) !== '' ? $titulo : ($seo['titulo_predeterminado'] ?? $this->nombreComercial()),
            'descripcion' => $descripcion !== null ? Str::limit(trim(preg_replace('/\s+/', ' ', $descripcion) ?? ''), 170, '…') : null,
            'canonica' => $canonica ?? url()->current(),
            'imagen' => $imagen,
            'indexable' => $indexable,
            'datosEstructurados' => array_map(
                fn (array $objeto): string => $this->json($objeto),
                [$this->organizacion(), ...$datosEstructurados],
            ),
        ];
    }

    /**
     * Organization con los datos públicos configurados en el ERP.
     *
     * @return array<string, mixed>
     */
    public function organizacion(): array
    {
        $empresa = $this->configuracion->grupo('empresa');
        $redes = array_values(array_filter($this->configuracion->grupo('redes_sociales')));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $this->nombreComercial(),
            'url' => route('home'),
            'logo' => is_file(public_path('brand/logo.webp')) ? asset('brand/logo.webp') : null,
            'email' => $empresa['correo_contacto'],
            'telephone' => $empresa['telefono'],
            'sameAs' => $redes === [] ? null : $redes,
        ], fn (mixed $valor): bool => $valor !== null && $valor !== '');
    }

    /**
     * @param  list<Miga>  $migas
     * @return array<string, mixed>
     */
    public function migas(array $migas): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $miga, int $indice): array => [
                '@type' => 'ListItem',
                'position' => $indice + 1,
                'name' => $miga['nombre'],
                'item' => $miga['url'],
            ], $migas, array_keys($migas)),
        ];
    }

    /**
     * Product con oferta solo si hay precio real; disponibilidad derivada de existencias.
     *
     * @param  list<string>  $imagenes
     * @return array<string, mixed>
     */
    public function producto(string $nombre, ?string $descripcion, ?string $sku, array $imagenes, string $url, ?int $precioCentavos, string $disponibilidad): array
    {
        $producto = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $nombre,
            'description' => $descripcion !== null ? Str::limit($descripcion, 500, '…') : null,
            'sku' => $sku,
            'image' => $imagenes === [] ? null : $imagenes,
            'url' => $url,
            'brand' => ['@type' => 'Brand', 'name' => $this->nombreComercial()],
        ], fn (mixed $valor): bool => $valor !== null && $valor !== '');

        if ($precioCentavos !== null && $precioCentavos > 0) {
            $producto['offers'] = [
                '@type' => 'Offer',
                'price' => self::importeDecimal($precioCentavos),
                'priceCurrency' => 'MXN',
                'availability' => match ($disponibilidad) {
                    'en_existencia' => 'https://schema.org/InStock',
                    'bajo_pedido' => 'https://schema.org/PreOrder',
                    default => 'https://schema.org/OutOfStock',
                },
                'url' => $url,
            ];
        }

        return $producto;
    }

    /**
     * Centavos a texto decimal sin flotantes (`123456` → `1234.56`).
     */
    public static function importeDecimal(int $centavos): string
    {
        $signo = $centavos < 0 ? '-' : '';
        $absoluto = abs($centavos);

        return $signo.intdiv($absoluto, 100).'.'.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    public function nombreComercial(): string
    {
        $nombre = $this->configuracion->grupo('empresa')['nombre_comercial'];
        $aplicacion = config('app.name');

        return $nombre ?? (is_string($aplicacion) ? $aplicacion : 'KREA LAB');
    }

    /**
     * @param  array<string, mixed>  $objeto
     */
    private function json(array $objeto): string
    {
        return (string) json_encode($objeto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
