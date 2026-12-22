<?php

namespace Database\Seeders;

use App\Enums\EstadoPagina;
use App\Enums\SuperficieSeccion;
use App\Enums\TipoPagina;
use App\Enums\TipoSeccion;
use App\Models\LineaNegocio;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use Illuminate\Database\Seeder;

/**
 * Estructura técnica mínima del CMS, toda en borrador y claramente marcada como pendiente.
 *
 * No inventa textos comerciales, políticas, tarifas, tiempos ni datos legales. Los únicos textos de marca
 * son los proporcionados por el propietario: «KREA LAB — Hecho para ti.» y «Si lo puedes imaginar,
 * podemos darle forma». Es idempotente: no modifica páginas o líneas que ya existan.
 */
class ContenidoSeeder extends Seeder
{
    public const string PENDIENTE = '**Pendiente de redacción del propietario.** Este texto es un marcador técnico: reemplázalo antes de publicar.';

    public const string PENDIENTE_LEGAL = '**Pendiente de redacción y aprobación legal del propietario.** Este texto es un marcador técnico: no publiques esta página hasta sustituirlo por el texto aprobado.';

    /** @var array<string, string> */
    private const array SERVICIOS = [
        'impresion-3d' => 'Impresión 3D',
        'grabado-laser' => 'Grabado láser',
        'corte-laser' => 'Corte láser',
        'prototipos-y-piezas-funcionales' => 'Prototipos y piezas funcionales',
        'personalizacion' => 'Personalización',
        'articulos-con-tu-marca' => 'Artículos con tu marca',
        'regalos' => 'Regalos',
        'decoracion' => 'Decoración',
        'soluciones-empresariales' => 'Soluciones empresariales',
    ];

    /** @var array<string, string> */
    private const array INSTITUCIONALES = [
        'nosotros' => 'Nosotros',
        'nuestra-historia' => 'Nuestra historia',
        'contacto' => 'Contacto',
        'envios' => 'Envíos',
        'formas-de-pago' => 'Formas de pago',
        'preguntas-frecuentes' => 'Preguntas frecuentes',
    ];

    /** @var array<string, string> */
    private const array LEGALES = [
        'cambios-y-devoluciones' => 'Cambios y devoluciones',
        'garantias' => 'Garantías',
        'aviso-de-privacidad' => 'Aviso de privacidad',
        'terminos-y-condiciones' => 'Términos y condiciones',
    ];

    /**
     * Líneas de negocio iniciales (sin publicar). Corte láser no está disponible hasta que el propietario la habilite.
     *
     * @var array<string, array{titulo: string, disponible: bool}>
     */
    private const array LINEAS = [
        'impresion-3d' => ['titulo' => 'Impresión 3D', 'disponible' => true],
        'grabado-laser' => ['titulo' => 'Grabado láser', 'disponible' => true],
        'corte-laser' => ['titulo' => 'Corte láser', 'disponible' => false],
    ];

    public function run(): void
    {
        $this->inicio();

        foreach (self::SERVICIOS as $slug => $titulo) {
            $this->pagina($slug, $titulo, TipoPagina::Servicio, [$this->textoLargo($titulo, self::PENDIENTE)]);
        }

        foreach (self::INSTITUCIONALES as $slug => $titulo) {
            $secciones = [$this->textoLargo($titulo, self::PENDIENTE)];

            if ($slug === 'preguntas-frecuentes') {
                $secciones[] = $this->seccion(TipoSeccion::Preguntas, ['titulo' => $titulo, 'categoria' => null]);
            }

            $this->pagina($slug, $titulo, TipoPagina::Institucional, $secciones);
        }

        foreach (self::LEGALES as $slug => $titulo) {
            $this->pagina($slug, $titulo, TipoPagina::Legal, [$this->textoLargo($titulo, self::PENDIENTE_LEGAL)]);
        }

        foreach (self::LINEAS as $slug => $linea) {
            if (LineaNegocio::query()->where('slug', $slug)->exists()) {
                continue;
            }

            LineaNegocio::query()->create([
                'titulo' => $linea['titulo'],
                'slug' => $slug,
                'resumen' => 'Pendiente de redacción del propietario.',
                'pagina_contenido_id' => PaginaContenido::query()->where('slug', $slug)->value('id'),
                'orden' => array_search($slug, array_keys(self::LINEAS), true) + 1,
                'visible' => true,
                'disponible' => $linea['disponible'],
                'publicada' => false,
            ]);
        }
    }

    private function inicio(): void
    {
        $this->pagina('inicio', 'Inicio', TipoPagina::Inicio, [
            $this->seccion(TipoSeccion::Hero, [
                'titular' => 'Si lo puedes imaginar, podemos darle forma',
                'eslogan' => 'KREA LAB — Hecho para ti.',
                'subtitulo' => null,
                'cta_primario' => ['texto' => 'Ver catálogo', 'url' => '/catalogo'],
            ], SuperficieSeccion::Marino, ['revelado' => true, 'escena3d' => true]),
            $this->seccion(TipoSeccion::IndiceLineas, ['titulo' => null]),
            $this->seccion(TipoSeccion::Proceso, ['titulo' => null]),
            $this->seccion(TipoSeccion::Llamado, [
                'titulo' => 'Pendiente de redacción del propietario',
                'texto' => null,
                'cta_primario' => ['texto' => 'Ver catálogo', 'url' => '/catalogo'],
            ]),
        ]);
    }

    /**
     * @param  list<array{tipo: TipoSeccion, superficie: SuperficieSeccion, efectos: array<string, bool>, datos: array<string, mixed>}>  $secciones
     */
    private function pagina(string $slug, string $titulo, TipoPagina $tipo, array $secciones): void
    {
        if (PaginaContenido::query()->where('slug', $slug)->exists()) {
            return;
        }

        $pagina = new PaginaContenido([
            'slug' => $slug,
            'titulo' => $titulo,
            'tipo' => $tipo,
            'requiere_aprobacion_legal' => $tipo === TipoPagina::Legal,
            'indexable' => true,
        ]);
        $pagina->estado = EstadoPagina::Borrador;
        $pagina->save();

        foreach ($secciones as $orden => $seccion) {
            SeccionContenido::query()->create([
                'pagina_contenido_id' => $pagina->id,
                'tipo' => $seccion['tipo'],
                'variante' => $seccion['tipo']->variantes()[0],
                'superficie' => $seccion['superficie'],
                'efectos' => EsquemaSecciones::normalizarEfectos($seccion['tipo'], $seccion['efectos']),
                'datos' => EsquemaSecciones::normalizar($seccion['tipo'], $seccion['datos']),
                'orden' => $orden + 1,
                'visible' => true,
            ]);
        }
    }

    /**
     * @return array{tipo: TipoSeccion, superficie: SuperficieSeccion, efectos: array<string, bool>, datos: array<string, mixed>}
     */
    private function textoLargo(string $titulo, string $markdown): array
    {
        return $this->seccion(TipoSeccion::TextoLargo, ['titulo' => $titulo, 'markdown' => $markdown], SuperficieSeccion::Blanco);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, bool>  $efectos
     * @return array{tipo: TipoSeccion, superficie: SuperficieSeccion, efectos: array<string, bool>, datos: array<string, mixed>}
     */
    private function seccion(TipoSeccion $tipo, array $datos, SuperficieSeccion $superficie = SuperficieSeccion::Crema, array $efectos = ['revelado' => true]): array
    {
        return ['tipo' => $tipo, 'superficie' => $superficie, 'efectos' => $efectos, 'datos' => $datos];
    }
}
