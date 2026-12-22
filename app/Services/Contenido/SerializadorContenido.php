<?php

namespace App\Services\Contenido;

use App\Enums\EstadoPagina;
use App\Enums\TipoPagina;
use App\Enums\TipoSeccion;
use App\Models\Coleccion;
use App\Models\EscenaProceso;
use App\Models\LineaNegocio;
use App\Models\PaginaContenido;
use App\Models\PreguntaFrecuente;
use App\Models\Producto;
use App\Models\SeccionContenido;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use App\Services\Tienda\PresentadorProductos;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

/**
 * Serializa páginas y secciones al contrato `resources/js/types/contenido.ts`.
 *
 * Las referencias (líneas, escenas, preguntas, productos, colecciones, medios) se resuelven en vivo:
 * un producto despublicado o una línea oculta desaparecen aunque la instantánea publicada los mencione.
 *
 * @phpstan-import-type MetaSeo from ConstructorSeo
 *
 * @phpstan-type SeccionGuardada array{id: int, tipo: string, variante: string, ancla: string|null, superficie: string, efectos: array<string, bool>, datos: array<string, mixed>}
 */
class SerializadorContenido
{
    public function __construct(
        private readonly SerializadorMedios $medios,
        private readonly MarkdownRestringido $markdown,
        private readonly PresentadorProductos $productos,
        private readonly ConstructorSeo $seo,
    ) {}

    /**
     * Instantánea publicable del borrador: solo secciones visibles, en orden.
     *
     * @return list<SeccionGuardada>
     */
    public function instantanea(PaginaContenido $pagina): array
    {
        return array_values($pagina->secciones()->where('visible', true)->get()
            ->map(fn (SeccionContenido $seccion): array => [
                'id' => $seccion->id,
                'tipo' => $seccion->tipo->value,
                'variante' => $seccion->variante,
                'ancla' => $seccion->ancla,
                'superficie' => $seccion->superficie->value,
                'efectos' => EsquemaSecciones::normalizarEfectos($seccion->tipo, $seccion->efectos),
                'datos' => EsquemaSecciones::normalizar($seccion->tipo, $seccion->datos),
            ])->all());
    }

    /**
     * @param  list<SeccionGuardada>  $secciones
     */
    public static function huella(array $secciones): string
    {
        return hash('sha256', (string) json_encode($secciones, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Página completa del contrato. En vista previa se usa el borrador y nunca es indexable.
     *
     * @param  list<array<string, mixed>>  $datosEstructurados
     * @return array{slug: string, titulo: string, pendienteAprobacion: bool, actualizadaEn: string|null, secciones: list<array<string, mixed>>, seo: MetaSeo}
     */
    public function pagina(PaginaContenido $pagina, bool $vistaPrevia = false, array $datosEstructurados = []): array
    {
        $secciones = $vistaPrevia ? $this->instantanea($pagina) : ($pagina->contenido_publicado ?? []);
        $pendiente = $vistaPrevia
            ? $pagina->requiere_aprobacion_legal && ($pagina->huella_aprobada === null || $pagina->huella_aprobada !== self::huella($secciones))
            : $pagina->pendienteAprobacion();

        $imagenSeo = $this->medios->porId($pagina->seo_imagen_id);
        $canonica = $this->canonicaSegura($pagina->seo_canonica) ?? $this->urlPublica($pagina);

        return [
            'slug' => $pagina->slug,
            'titulo' => $pagina->titulo,
            'pendienteAprobacion' => $pendiente,
            'actualizadaEn' => ($vistaPrevia ? $pagina->updated_at : $pagina->publicada_en)?->toIso8601String(),
            'secciones' => $this->secciones($secciones),
            'seo' => $this->seo->meta(
                titulo: $pagina->seo_titulo ?? ($pagina->tipo === TipoPagina::Inicio ? null : $pagina->titulo),
                descripcion: $pagina->seo_descripcion,
                canonica: $canonica,
                imagen: $imagenSeo['url'] ?? null,
                indexable: ! $vistaPrevia && $pagina->esIndexable(),
                datosEstructurados: $datosEstructurados,
            ),
        ];
    }

    /**
     * @param  list<SeccionGuardada>  $secciones
     * @return list<array<string, mixed>>
     */
    public function secciones(array $secciones): array
    {
        $this->medios->precargar($this->idsMedios($secciones));

        $resultado = [];

        foreach ($secciones as $seccion) {
            $tipo = TipoSeccion::tryFrom($seccion['tipo']);

            if ($tipo === null) {
                continue;
            }

            $datos = EsquemaSecciones::normalizar($tipo, $seccion['datos']);
            $variante = in_array($seccion['variante'], $tipo->variantes(), true) ? $seccion['variante'] : $tipo->variantes()[0];

            $resultado[] = [
                'id' => $seccion['id'],
                'tipo' => $tipo->value,
                'variante' => $variante,
                'ancla' => $seccion['ancla'],
                'superficie' => $seccion['superficie'],
                'efectos' => EsquemaSecciones::normalizarEfectos($tipo, $seccion['efectos']),
                'datos' => $this->datos($tipo, $datos),
            ];
        }

        return $resultado;
    }

    public function urlPublica(PaginaContenido $pagina): string
    {
        return match ($pagina->tipo) {
            TipoPagina::Inicio => route('home'),
            TipoPagina::Servicio => route('tienda.servicios.show', $pagina->slug),
            TipoPagina::Institucional, TipoPagina::Legal => route('tienda.paginas.show', $pagina->slug),
        };
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>|stdClass
     */
    private function datos(TipoSeccion $tipo, array $d): array|stdClass
    {
        $texto = fn (string $campo): ?string => is_string($d[$campo] ?? null) ? $d[$campo] : null;
        $entero = fn (string $campo): ?int => is_int($d[$campo] ?? null) ? $d[$campo] : null;
        $enlace = fn (string $campo): ?array => is_array($d[$campo] ?? null) ? ['texto' => (string) $d[$campo]['texto'], 'url' => (string) $d[$campo]['url']] : null;

        return match ($tipo) {
            TipoSeccion::Hero => [
                'titular' => (string) $texto('titular'),
                'subtitulo' => $texto('subtitulo'),
                'eslogan' => $texto('eslogan'),
                'ctaPrimario' => $enlace('cta_primario'),
                'ctaSecundario' => $enlace('cta_secundario'),
                'medioRespaldo' => $this->medios->porId($entero('medio_respaldo_id')),
            ],
            TipoSeccion::Manifiesto => [
                'texto' => (string) $texto('texto'),
                'medio' => $this->medios->porId($entero('medio_id')),
            ],
            TipoSeccion::IndiceLineas => [
                'titulo' => $texto('titulo'),
                'lineas' => $this->lineas(),
            ],
            TipoSeccion::Marquee => [
                'lineaSolida' => (string) $texto('linea_solida'),
                'lineaContorno' => (string) $texto('linea_contorno'),
            ],
            TipoSeccion::Proceso => [
                'titulo' => $texto('titulo'),
                'escenas' => $this->escenas(),
            ],
            TipoSeccion::Productos => [
                'titulo' => (string) $texto('titulo'),
                'texto' => $texto('texto'),
                'enlace' => $enlace('enlace'),
                'productos' => $this->productosSeccion($d),
            ],
            TipoSeccion::Colecciones => [
                'titulo' => (string) $texto('titulo'),
                'colecciones' => $this->colecciones(is_array($d['coleccion_ids'] ?? null) ? $d['coleccion_ids'] : []),
            ],
            TipoSeccion::TextoMedio => [
                'titulo' => (string) $texto('titulo'),
                'texto' => (string) $texto('texto'),
                'medio' => $this->medios->porId($entero('medio_id')),
                'enlace' => $enlace('enlace'),
                'barridoLaser' => (bool) ($d['barrido_laser'] ?? false),
            ],
            TipoSeccion::Capas => new stdClass,
            TipoSeccion::Preguntas => [
                'titulo' => (string) $texto('titulo'),
                'preguntas' => $this->preguntas($texto('categoria')),
            ],
            TipoSeccion::Llamado => [
                'titulo' => (string) $texto('titulo'),
                'texto' => $texto('texto'),
                'ctaPrimario' => $enlace('cta_primario'),
                'ctaSecundario' => $enlace('cta_secundario'),
            ],
            TipoSeccion::TextoLargo => [
                'titulo' => $texto('titulo'),
                'html' => $this->markdown->convertir((string) $texto('markdown')),
            ],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lineas(): array
    {
        $lineas = LineaNegocio::query()->where('publicada', true)->where('visible', true)
            ->with(['medio', 'pagina:id,slug,tipo,estado,contenido_publicado', 'categoria:id,slug,visible,deleted_at', 'coleccion:id,slug,visible,deleted_at'])
            ->orderBy('orden')->orderBy('id')->get();

        return array_values($lineas->map(fn (LineaNegocio $linea): array => [
            'id' => $linea->id,
            'slug' => $linea->slug,
            'titulo' => $linea->titulo,
            'resumen' => $linea->resumen,
            'medio' => $linea->medio !== null ? $this->medios->desdeArchivo($linea->medio) : null,
            'url' => $linea->disponible ? $this->urlLinea($linea) : null,
            'disponible' => (bool) $linea->disponible,
        ])->all());
    }

    public function urlLinea(LineaNegocio $linea): ?string
    {
        if ($linea->pagina !== null && $linea->pagina->estado === EstadoPagina::Publicada && $linea->pagina->contenido_publicado !== null) {
            return $this->urlPublica($linea->pagina);
        }

        if ($linea->categoria !== null && $linea->categoria->visible) {
            return route('tienda.categorias.show', $linea->categoria->slug);
        }

        if ($linea->coleccion !== null && $linea->coleccion->visible) {
            return route('tienda.colecciones.show', $linea->coleccion->slug);
        }

        return null;
    }

    /**
     * @return list<array{id: int, palabra: string, frase: string, medio: array<string, mixed>|null}>
     */
    private function escenas(): array
    {
        return array_values(EscenaProceso::query()->where('visible', true)->with('medio')->orderBy('orden')->orderBy('id')->get()
            ->map(fn (EscenaProceso $escena): array => [
                'id' => $escena->id,
                'palabra' => $escena->palabra,
                'frase' => $escena->frase,
                'medio' => $escena->medio !== null ? $this->medios->desdeArchivo($escena->medio) : null,
            ])->all());
    }

    /**
     * @return list<array{id: int, pregunta: string, respuesta: string, categoria: string|null}>
     */
    private function preguntas(?string $categoria): array
    {
        return array_values(PreguntaFrecuente::query()
            ->where('publicada', true)
            ->when($categoria !== null, fn (Builder $consulta) => $consulta->where('categoria', $categoria))
            ->orderBy('categoria')->orderBy('orden')->orderBy('id')
            ->get()
            ->map(fn (PreguntaFrecuente $pregunta): array => [
                'id' => $pregunta->id,
                'pregunta' => $pregunta->pregunta,
                'respuesta' => $pregunta->respuesta,
                'categoria' => $pregunta->categoria,
            ])->all());
    }

    /**
     * @param  array<string, mixed>  $d
     * @return list<array<string, mixed>>
     */
    private function productosSeccion(array $d): array
    {
        $limite = is_int($d['limite'] ?? null) ? max(1, min(EsquemaSecciones::MAXIMO_PRODUCTOS, $d['limite'])) : 8;
        $consulta = $this->productos->consultaPublica();
        /** @var list<int> $seleccion */
        $seleccion = is_array($d['producto_ids'] ?? null) ? $d['producto_ids'] : [];

        match ($d['fuente'] ?? 'destacados') {
            'coleccion' => $consulta->whereHas('colecciones', fn (Builder $c) => $c->where('colecciones.id', $d['coleccion_id'] ?? 0)->where('visible', true)),
            'categoria' => $consulta->where('categoria_producto_id', $d['categoria_producto_id'] ?? 0),
            'seleccion' => $consulta->whereIn('id', $seleccion === [] ? [0] : $seleccion),
            default => $consulta->where('destacado', true),
        };

        $productos = $consulta->orderBy('orden')->orderByDesc('publicado_en')->limit($limite)->get();

        if (($d['fuente'] ?? null) === 'seleccion') {
            $posiciones = array_flip($seleccion);
            $productos = $productos->sortBy(fn (Producto $producto): int => $posiciones[$producto->id] ?? PHP_INT_MAX)->values();
        }

        return array_values($productos->map(fn (Producto $producto): array => $this->productos->resumen($producto))->all());
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<array<string, mixed>>
     */
    private function colecciones(array $ids): array
    {
        $ids = array_values(array_filter($ids, 'is_int'));

        $colecciones = Coleccion::query()
            ->where('visible', true)
            ->when($ids === [], fn (Builder $consulta) => $consulta->where('destacada', true), fn (Builder $consulta) => $consulta->whereIn('id', $ids))
            ->orderBy('orden')->orderBy('nombre')
            ->limit(12)
            ->get();

        if ($ids !== []) {
            $posiciones = array_flip($ids);
            $colecciones = $colecciones->sortBy(fn (Coleccion $coleccion): int => $posiciones[$coleccion->id] ?? PHP_INT_MAX)->values();
        }

        return array_values($colecciones->map(fn (Coleccion $coleccion): array => [
            'id' => $coleccion->id,
            'slug' => $coleccion->slug,
            'nombre' => $coleccion->nombre,
            'descripcion' => $coleccion->descripcion,
            'url' => route('tienda.colecciones.show', $coleccion->slug),
            'medio' => $this->medios->desdeRutaPublica($coleccion->imagen_ruta, $coleccion->nombre),
        ])->all());
    }

    /**
     * @param  list<SeccionGuardada>  $secciones
     * @return list<int>
     */
    private function idsMedios(array $secciones): array
    {
        $ids = [];

        foreach ($secciones as $seccion) {
            foreach (['medio_id', 'medio_respaldo_id'] as $campo) {
                if (is_int($seccion['datos'][$campo] ?? null)) {
                    $ids[] = $seccion['datos'][$campo];
                }
            }
        }

        return $ids;
    }

    /**
     * Solo se acepta una canónica absoluta https del mismo sitio o una ruta interna.
     */
    private function canonicaSegura(?string $canonica): ?string
    {
        if ($canonica === null || $canonica === '') {
            return null;
        }

        if (str_starts_with($canonica, '/') && ! str_starts_with($canonica, '//')) {
            return url($canonica);
        }

        return str_starts_with($canonica, 'https://') ? $canonica : null;
    }
}
