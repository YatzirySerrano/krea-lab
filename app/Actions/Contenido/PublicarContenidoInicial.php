<?php

namespace App\Actions\Contenido;

use App\Enums\EstadoPagina;
use App\Enums\MetodoIntentoPago;
use App\Enums\SuperficieSeccion;
use App\Enums\TipoSeccion;
use App\Models\ArchivoMedio;
use App\Models\ConfiguracionPasarela;
use App\Models\EscenaProceso;
use App\Models\LineaNegocio;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use App\Services\Contenido\SerializadorContenido;
use App\Services\Pagos\PasarelaPagos;
use App\Support\Contenido\ContenidoInicial;
use Database\Seeders\ContenidoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Publicación inicial segura e idempotente del sitio (`php artisan krea:publicar-contenido-inicial`).
 *
 * 1. Crea la estructura que falte (`ContenidoSeeder`, todo en borrador).
 * 2. Importa a la biblioteca las fotografías versionadas en `database/seeders/medios/` (mismo servicio de carga y
 *    optimización que el ERP) si aún no están.
 * 3. Crea las escenas del proceso solo si no hay ninguna, y redacta las líneas de negocio que sigan con el resumen
 *    provisional del seeder.
 * 4. Reemplaza y publica solo las páginas que siguen **intactas desde el seeder**: en borrador, nunca publicadas,
 *    con el mismo título, sin SEO capturado y con exactamente las secciones del seeder. Cualquier página editada o
 *    publicada por el propietario se respeta. Las legales y las que dependen de hechos del propietario quedan en
 *    borrador; contacto, envíos y formas de pago se publican solo si la configuración del ERP las respalda.
 *
 * Nunca modifica configuraciones. Cada cambio se audita (modelos `Auditable`, `PublicarPagina` y un resumen final).
 *
 * @phpstan-type Accion array{elemento: string, accion: string, detalle: string}
 * @phpstan-type EntradaMedio array{archivo: string, alt: string, foco_x: int, foco_y: int, credito: string, licencia: string, origen: string}
 */
class PublicarContenidoInicial
{
    public function __construct(
        private readonly GestionarMedios $medios,
        private readonly PublicarPagina $publicador,
        private readonly SerializadorContenido $serializador,
        private readonly ServicioConfiguracion $configuracion,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @return list<Accion>
     */
    public function ejecutar(bool $simular = false): array
    {
        $acciones = [];

        if (! $simular) {
            (new ContenidoSeeder)->run();
        }

        $idsMedios = $this->importarMedios($simular, $acciones);
        $medio = fn (string $archivo): ?int => $idsMedios[$archivo] ?? null;

        $ejecutar = function () use ($simular, $medio, &$acciones): void {
            $this->escenas($simular, $medio, $acciones);
            $this->lineas($simular, $medio, $acciones);
            $this->paginas($simular, $medio, $acciones);
        };

        $simular ? $ejecutar() : DB::transaction($ejecutar);

        if (! $simular) {
            $conteo = array_count_values(array_column($acciones, 'accion'));

            $this->auditoria->registrar(
                accion: 'publicar_contenido_inicial',
                modulo: 'contenido',
                descripcion: 'Publicación inicial del contenido del sitio',
                contexto: ['acciones' => $conteo, 'publicadas' => array_column(array_filter($acciones, fn (array $accion): bool => $accion['accion'] === 'publicada'), 'elemento')],
            );
        }

        return $acciones;
    }

    public static function directorioMedios(): string
    {
        $directorio = config('krea.medios_iniciales');

        return rtrim(is_string($directorio) ? $directorio : database_path('seeders/medios'), '/');
    }

    /**
     * Entradas del manifiesto `database/seeders/medios/medios.json` (vacío si no existe).
     *
     * @return list<EntradaMedio>
     */
    public static function manifiesto(): array
    {
        $ruta = self::directorioMedios().'/medios.json';

        if (! is_file($ruta)) {
            return [];
        }

        $entradas = json_decode((string) file_get_contents($ruta), true);

        if (! is_array($entradas)) {
            return [];
        }

        $validas = [];

        foreach ($entradas as $entrada) {
            if (is_array($entrada) && is_string($entrada['archivo'] ?? null) && preg_match('/^[a-z0-9-]+\.webp$/', $entrada['archivo']) === 1
                && is_file(self::directorioMedios().'/'.$entrada['archivo'])) {
                $validas[] = [
                    'archivo' => $entrada['archivo'],
                    'alt' => (string) ($entrada['alt'] ?? ''),
                    'foco_x' => max(0, min(100, (int) ($entrada['foco_x'] ?? 50))),
                    'foco_y' => max(0, min(100, (int) ($entrada['foco_y'] ?? 50))),
                    'credito' => (string) ($entrada['credito'] ?? ''),
                    'licencia' => (string) ($entrada['licencia'] ?? ''),
                    'origen' => (string) ($entrada['origen'] ?? ''),
                ];
            }
        }

        return $validas;
    }

    /**
     * @param  list<Accion>  $acciones
     * @return array<string, int>
     */
    private function importarMedios(bool $simular, array &$acciones): array
    {
        $ids = [];

        foreach (self::manifiesto() as $entrada) {
            $existente = ArchivoMedio::query()->where('nombre_original', $entrada['archivo'])->value('id');

            if ($existente !== null) {
                $ids[$entrada['archivo']] = (int) $existente;

                continue;
            }

            if ($simular) {
                $acciones[] = ['elemento' => "Medio {$entrada['archivo']}", 'accion' => 'importaria', 'detalle' => $entrada['credito']];

                continue;
            }

            $ruta = self::directorioMedios().'/'.$entrada['archivo'];
            $medio = $this->medios->subir(new UploadedFile($ruta, $entrada['archivo'], 'image/webp', null, true), null, [
                'texto_alternativo' => mb_substr($entrada['alt'], 0, 300),
                'es_decorativa' => false,
                'foco_x' => $entrada['foco_x'],
                'foco_y' => $entrada['foco_y'],
                'credito' => mb_substr($entrada['credito'], 0, 200),
                'licencia' => mb_substr($entrada['licencia'], 0, 200),
            ], null);

            $ids[$entrada['archivo']] = $medio->id;
            $acciones[] = ['elemento' => "Medio {$entrada['archivo']}", 'accion' => 'importado', 'detalle' => $entrada['credito']];
        }

        return $ids;
    }

    /**
     * @param  \Closure(string): ?int  $medio
     * @param  list<Accion>  $acciones
     */
    private function escenas(bool $simular, \Closure $medio, array &$acciones): void
    {
        if (EscenaProceso::query()->exists()) {
            $acciones[] = ['elemento' => 'Escenas del proceso', 'accion' => 'sin_cambios', 'detalle' => 'Ya existen escenas; no se modifican.'];

            return;
        }

        foreach (ContenidoInicial::ESCENAS as $orden => $escena) {
            if (! $simular) {
                EscenaProceso::query()->create([
                    'palabra' => $escena['palabra'],
                    'frase' => $escena['frase'],
                    'archivo_medio_id' => $medio($escena['imagen']),
                    'orden' => $orden + 1,
                    'visible' => true,
                ]);
            }

            $acciones[] = ['elemento' => "Escena «{$escena['palabra']}»", 'accion' => $simular ? 'crearia' : 'creada', 'detalle' => ''];
        }
    }

    /**
     * Solo líneas con el resumen provisional del seeder, sin publicar y sin imagen.
     *
     * @param  \Closure(string): ?int  $medio
     * @param  list<Accion>  $acciones
     */
    private function lineas(bool $simular, \Closure $medio, array &$acciones): void
    {
        foreach (ContenidoInicial::LINEAS as $slug => $definicion) {
            $linea = LineaNegocio::query()->where('slug', $slug)->first();

            if ($linea === null) {
                continue;
            }

            if ($linea->publicada || $linea->resumen !== ContenidoSeeder::RESUMEN_PENDIENTE || $linea->archivo_medio_id !== null) {
                $acciones[] = ['elemento' => "Línea «{$linea->titulo}»", 'accion' => 'omitida', 'detalle' => 'Editada o publicada por el propietario.'];

                continue;
            }

            if (! $simular) {
                $linea->fill([
                    'resumen' => $definicion['resumen'],
                    'archivo_medio_id' => $medio($definicion['imagen']),
                    'publicada' => true,
                ])->save();
            }

            $acciones[] = ['elemento' => "Línea «{$linea->titulo}»", 'accion' => $simular ? 'publicaria' : 'publicada', 'detalle' => $linea->disponible ? 'Disponible.' : 'Se muestra como «próximamente».'];
        }
    }

    /**
     * @param  \Closure(string): ?int  $medio
     * @param  list<Accion>  $acciones
     */
    private function paginas(bool $simular, \Closure $medio, array &$acciones): void
    {
        $semillas = ContenidoSeeder::paginas();
        $iniciales = ContenidoInicial::paginas($medio, $this->metodosPago());
        $condiciones = $this->condiciones();

        foreach ($semillas as $slug => $semilla) {
            $pagina = PaginaContenido::query()->where('slug', $slug)->first();
            $elemento = "Página «{$semilla['titulo']}»";

            if ($pagina !== null && ! $this->intacta($pagina, $semilla)) {
                $acciones[] = ['elemento' => $elemento, 'accion' => 'omitida', 'detalle' => $pagina->estaPublicada() || $pagina->publicada_en !== null
                    ? 'Ya fue publicada; no se modifica.'
                    : 'Editada por el propietario; no se modifica.'];

                continue;
            }

            $motivoBorrador = ContenidoInicial::SIEMPRE_EN_BORRADOR[$slug] ?? $condiciones[$slug] ?? (isset($iniciales[$slug]) ? null : 'Sin contenido inicial.');

            if ($motivoBorrador !== null) {
                $acciones[] = ['elemento' => $elemento, 'accion' => $pagina === null ? 'crearia' : 'en_borrador', 'detalle' => $motivoBorrador];

                continue;
            }

            if ($simular || $pagina === null) {
                $acciones[] = ['elemento' => $elemento, 'accion' => 'publicaria', 'detalle' => count($iniciales[$slug]['secciones']).' secciones.'];

                continue;
            }

            $this->reemplazar($pagina, $iniciales[$slug]);
            $this->publicador->publicar($pagina, null);
            $acciones[] = ['elemento' => $elemento, 'accion' => 'publicada', 'detalle' => count($iniciales[$slug]['secciones']).' secciones.'];
        }
    }

    /**
     * La página sigue exactamente como la dejó `ContenidoSeeder` (nadie la ha tocado).
     *
     * @param  array{titulo: string, tipo: mixed, secciones: list<array{tipo: TipoSeccion, superficie: SuperficieSeccion, efectos: array<string, bool>, datos: array<string, mixed>}>}  $semilla
     */
    private function intacta(PaginaContenido $pagina, array $semilla): bool
    {
        if ($pagina->estado !== EstadoPagina::Borrador || $pagina->contenido_publicado !== null || $pagina->publicada_en !== null
            || $pagina->titulo !== $semilla['titulo'] || $pagina->seo_titulo !== null || $pagina->seo_descripcion !== null
            || $pagina->seo_imagen_id !== null || $pagina->seo_canonica !== null) {
            return false;
        }

        $actuales = $pagina->secciones()->get()->map(fn (SeccionContenido $seccion): array => [
            $seccion->tipo->value,
            $seccion->variante,
            $seccion->ancla,
            $seccion->superficie->value,
            EsquemaSecciones::normalizarEfectos($seccion->tipo, $seccion->efectos),
            EsquemaSecciones::normalizar($seccion->tipo, $seccion->datos),
            (bool) $seccion->visible,
        ])->all();

        $esperadas = array_map(fn (array $seccion): array => [
            $seccion['tipo']->value,
            $seccion['tipo']->variantes()[0],
            null,
            $seccion['superficie']->value,
            EsquemaSecciones::normalizarEfectos($seccion['tipo'], $seccion['efectos']),
            EsquemaSecciones::normalizar($seccion['tipo'], $seccion['datos']),
            true,
        ], $semilla['secciones']);

        return $actuales === $esperadas;
    }

    /**
     * @param  array{seo_descripcion: string|null, secciones: list<array{tipo: TipoSeccion, variante: string, superficie: SuperficieSeccion, efectos: array<string, bool>, datos: array<string, mixed>}>}  $inicial
     */
    private function reemplazar(PaginaContenido $pagina, array $inicial): void
    {
        $pagina->secciones()->get()->each(fn (SeccionContenido $seccion) => $seccion->delete());

        foreach ($inicial['secciones'] as $orden => $seccion) {
            SeccionContenido::query()->create([
                'pagina_contenido_id' => $pagina->id,
                'tipo' => $seccion['tipo'],
                'variante' => $seccion['variante'],
                'superficie' => $seccion['superficie'],
                'efectos' => EsquemaSecciones::normalizarEfectos($seccion['tipo'], $seccion['efectos']),
                'datos' => EsquemaSecciones::normalizar($seccion['tipo'], $seccion['datos']),
                'orden' => $orden + 1,
                'visible' => true,
            ]);
        }

        $pagina->fill(['seo_descripcion' => $inicial['seo_descripcion']])->save();
    }

    /**
     * Páginas que solo se publican si la configuración del ERP las respalda (slug => motivo para dejarlas en borrador).
     *
     * @return array<string, string>
     */
    private function condiciones(): array
    {
        $condiciones = [];
        $empresa = $this->configuracion->grupo('empresa');
        $contacto = $this->configuracion->grupo('contacto_publico');

        if ($empresa['correo_contacto'] === null && $empresa['telefono'] === null && $contacto['whatsapp'] === null) {
            $condiciones['contacto'] = 'No hay correo, teléfono ni WhatsApp público configurado en el ERP.';
        }

        if ($this->serializador->metodosEnvio() === []) {
            $condiciones['envios'] = 'No hay métodos de envío activos con tarifa en el ERP.';
        }

        if ($this->metodosPago() === []) {
            $condiciones['formas-de-pago'] = 'La pasarela no tiene métodos de pago habilitados o no está disponible.';
        }

        return $condiciones;
    }

    /**
     * @return list<MetodoIntentoPago>
     */
    private function metodosPago(): array
    {
        $configuracion = ConfiguracionPasarela::vigente();

        if (! $configuracion->exists || ! app(PasarelaPagos::class)->disponible()) {
            return [];
        }

        return $configuracion->metodosHabilitados();
    }
}
