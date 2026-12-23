<?php

use App\Actions\Contenido\PublicarContenidoInicial;
use App\Enums\EstadoPagina;
use App\Enums\MetodoIntentoPago;
use App\Enums\TipoMetodoEnvio;
use App\Enums\TipoPagina;
use App\Enums\TipoSeccion;
use App\Models\ArchivoMedio;
use App\Models\Configuracion;
use App\Models\EscenaProceso;
use App\Models\LineaNegocio;
use App\Models\MetodoEnvio;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Models\RegistroAuditoria;
use App\Models\SeccionContenido;
use App\Models\VarianteProducto;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use App\Services\Contenido\SerializadorContenido;
use App\Support\Contenido\ContenidoInicial;
use Database\Seeders\ContenidoSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

const LEGALES_INICIALES = ['aviso-de-privacidad', 'terminos-y-condiciones', 'cambios-y-devoluciones', 'garantias'];

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');

    $this->directorioMedios = storage_path('framework/testing/medios-iniciales-'.uniqid());
    File::ensureDirectoryExists($this->directorioMedios);

    $manifiesto = [];

    foreach (['impresion-boquilla.webp', 'grabado-laser-madera.webp', 'impresion-capas.webp'] as $archivo) {
        $imagen = imagecreatetruecolor(640, 400);
        imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 20, 40, 70));
        imagewebp($imagen, "{$this->directorioMedios}/{$archivo}", 70);
        $manifiesto[] = ['archivo' => $archivo, 'alt' => "Proceso {$archivo}", 'foco_x' => 40, 'foco_y' => 60, 'credito' => 'Foto: Autora / Unsplash', 'licencia' => 'Unsplash License', 'origen' => 'https://unsplash.com/photos/x'];
    }

    File::put("{$this->directorioMedios}/medios.json", (string) json_encode($manifiesto));
    config(['krea.medios_iniciales' => $this->directorioMedios]);
});

afterEach(function () {
    File::deleteDirectory($this->directorioMedios);
});

/**
 * Estado comparable del contenido (sin marcas de tiempo).
 *
 * @return array<string, mixed>
 */
function estadoContenido(): array
{
    return [
        'paginas' => PaginaContenido::query()->orderBy('slug')->get(['slug', 'estado', 'huella_publicada', 'seo_descripcion'])->toArray(),
        'secciones' => SeccionContenido::query()->orderBy('id')->get(['id', 'pagina_contenido_id', 'tipo', 'datos', 'orden'])->toArray(),
        'lineas' => LineaNegocio::query()->orderBy('id')->get(['slug', 'resumen', 'publicada', 'archivo_medio_id'])->toArray(),
        'escenas' => EscenaProceso::query()->count(),
        'medios' => ArchivoMedio::query()->count(),
    ];
}

function pagina(string $slug): PaginaContenido
{
    return PaginaContenido::query()->where('slug', $slug)->sole();
}

test('the initial publication is idempotent: a second run changes nothing', function () {
    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();
    $primera = estadoContenido();

    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    expect(estadoContenido())->toBe($primera)
        ->and($primera['medios'])->toBe(3)
        ->and($primera['escenas'])->toBe(count(ContenidoInicial::ESCENAS));
});

test('the dry run reports the plan and writes nothing', function () {
    $antes = estadoContenido();
    $auditoria = RegistroAuditoria::query()->count();

    $this->artisan('krea:publicar-contenido-inicial', ['--dry-run' => true])
        ->expectsOutputToContain('Simulación')
        ->expectsOutputToContain('publicaria')
        ->assertSuccessful();

    expect(estadoContenido())->toBe($antes)
        ->and(RegistroAuditoria::query()->count())->toBe($auditoria)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('home is published with its sections, images and lines, and legal pages stay as drafts', function () {
    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    $inicio = pagina('inicio');
    $tipos = array_column($inicio->contenido_publicado ?? [], 'tipo');

    expect($inicio->estado)->toBe(EstadoPagina::Publicada)
        ->and($tipos)->toBe(['hero', 'manifiesto', 'indice_lineas', 'galeria', 'proceso', 'colecciones', 'productos', 'personalizacion', 'envios', 'marquee', 'llamado']);

    $hero = $inicio->contenido_publicado[0]['datos'];
    expect($hero['titular'])->toBe('Si lo puedes imaginar, podemos darle forma')
        ->and($hero['eslogan'])->toBe('KREA LAB — Hecho para ti.')
        ->and($hero['cta_primario'])->toEqual(['texto' => 'Explorar productos', 'url' => '/catalogo'])
        ->and($hero['cta_secundario'])->toEqual(['texto' => 'Solicitar cotización', 'url' => '/paginas/contacto'])
        ->and($hero['medio_respaldo_id'])->toBe(ArchivoMedio::query()->where('nombre_original', 'impresion-boquilla.webp')->value('id'));

    $medio = ArchivoMedio::query()->where('nombre_original', 'impresion-boquilla.webp')->sole();
    expect($medio->credito)->toBe('Foto: Autora / Unsplash')
        ->and($medio->foco_x)->toBe(40)
        ->and($medio->subido_por)->toBeNull()
        ->and($medio->variantes)->not->toBeEmpty();

    foreach (LEGALES_INICIALES as $slug) {
        $legal = pagina($slug);
        expect($legal->estado)->toBe(EstadoPagina::Borrador)
            ->and($legal->requiere_aprobacion_legal)->toBeTrue()
            ->and($legal->contenido_publicado)->toBeNull()
            ->and($legal->secciones()->sole()->datos['markdown'])->toBe(ContenidoSeeder::PENDIENTE_LEGAL);
    }

    foreach (['nuestra-historia', 'preguntas-frecuentes', 'corte-laser', 'contacto', 'envios', 'formas-de-pago'] as $slug) {
        expect(pagina($slug)->estado)->toBe(EstadoPagina::Borrador);
    }

    foreach (['impresion-3d', 'grabado-laser', 'personalizacion', 'prototipos-y-piezas-funcionales', 'articulos-con-tu-marca', 'regalos', 'decoracion', 'soluciones-empresariales', 'nosotros'] as $slug) {
        expect(pagina($slug)->estado)->toBe(EstadoPagina::Publicada);
    }

    expect(LineaNegocio::query()->where('publicada', true)->pluck('disponible', 'slug')->all())
        ->toBe(['impresion-3d' => true, 'grabado-laser' => true, 'corte-laser' => false])
        ->and(RegistroAuditoria::query()->where('accion', 'publicar_contenido_inicial')->count())->toBe(1);
});

test('the public home omits products, collections and shipping that do not exist and hides links to unpublished pages', function () {
    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    $secciones = app(SerializadorContenido::class)->pagina(pagina('inicio'))['secciones'];
    $porTipo = collect($secciones)->keyBy('tipo');

    expect($porTipo->keys()->all())->not->toContain('productos', 'colecciones', 'envios')
        ->and($porTipo['hero']['datos']['ctaSecundario'])->toBeNull()
        ->and($porTipo['hero']['datos']['ctaPrimario'])->toBe(['texto' => 'Explorar productos', 'url' => '/catalogo'])
        ->and($porTipo['galeria']['datos']['imagenes'])->toHaveCount(2)
        ->and($porTipo['galeria']['datos']['barridoLaser'])->toBeTrue()
        ->and($porTipo['proceso']['datos']['escenas'])->toHaveCount(4)
        ->and(array_column($porTipo['indice_lineas']['datos']['lineas'], 'disponible'))->toBe([true, true, false]);

    $this->get(route('home'))->assertOk();
});

test('real products and active shipping methods appear when they exist', function () {
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->publicado()->create(['destacado' => true])]);
    MetodoEnvio::query()->forceCreate(['nombre' => 'Recoger en el taller', 'clave' => 'recoger', 'tipo' => TipoMetodoEnvio::RecogerEnTienda, 'activo' => true, 'orden' => 0]);

    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    $tipos = array_column(app(SerializadorContenido::class)->pagina(pagina('inicio'))['secciones'], 'tipo');

    expect($tipos)->toContain('productos', 'envios')
        ->and(pagina('envios')->estado)->toBe(EstadoPagina::Publicada);
});

test('contact is published only when a public channel is configured, and then the quote button appears', function () {
    Configuracion::query()->create(['grupo' => 'empresa', 'clave' => 'correo_contacto', 'valor' => 'hola@ejemplo.test']);

    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    $hero = app(SerializadorContenido::class)->pagina(pagina('inicio'))['secciones'][0]['datos'];

    expect(pagina('contacto')->estado)->toBe(EstadoPagina::Publicada)
        ->and($hero['ctaSecundario'])->toBe(['texto' => 'Solicitar cotización', 'url' => '/paginas/contacto']);
});

test('pages edited or published by the owner, edited lines and configuration are never overwritten', function () {
    $nosotros = pagina('nosotros');
    $nosotros->secciones()->sole()->update(['datos' => ['titulo' => 'Nosotros', 'markdown' => 'Texto del propietario.']]);
    $inicio = pagina('inicio');
    $inicio->forceFill(['estado' => EstadoPagina::Publicada, 'contenido_publicado' => [], 'publicada_en' => now()])->save();
    $regalos = pagina('regalos');
    $regalos->update(['seo_descripcion' => 'Descripción del propietario']);
    LineaNegocio::query()->where('slug', 'grabado-laser')->update(['resumen' => 'Resumen del propietario.']);
    Configuracion::query()->create(['grupo' => 'pie_pagina', 'clave' => 'descripcion', 'valor' => 'Del propietario']);
    $configuraciones = Configuracion::query()->get(['grupo', 'clave', 'valor'])->toArray();
    $seccionesInicio = $inicio->secciones()->pluck('datos', 'id')->all();

    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    expect(pagina('nosotros')->estado)->toBe(EstadoPagina::Borrador)
        ->and(pagina('nosotros')->secciones()->sole()->datos['markdown'])->toBe('Texto del propietario.')
        ->and(pagina('inicio')->contenido_publicado)->toBe([])
        ->and(pagina('inicio')->secciones()->pluck('datos', 'id')->all())->toBe($seccionesInicio)
        ->and(pagina('regalos')->estado)->toBe(EstadoPagina::Borrador)
        ->and(LineaNegocio::query()->where('slug', 'grabado-laser')->value('resumen'))->toBe('Resumen del propietario.')
        ->and(LineaNegocio::query()->where('slug', 'grabado-laser')->value('publicada'))->toBeFalsy()
        ->and(Configuracion::query()->get(['grupo', 'clave', 'valor'])->toArray())->toBe($configuraciones)
        ->and(pagina('impresion-3d')->estado)->toBe(EstadoPagina::Publicada);
});

test('missing pages are created and published', function () {
    pagina('decoracion')->delete();

    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    expect(pagina('decoracion')->estado)->toBe(EstadoPagina::Publicada)
        ->and(pagina('decoracion')->tipo)->toBe(TipoPagina::Servicio);
});

test('no published page contains the pending marker, prices or invented figures', function () {
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->publicado()->create(['destacado' => true])]);

    $this->artisan('krea:publicar-contenido-inicial')->assertSuccessful();

    $publicadas = PaginaContenido::query()->publicadas()->get();
    expect($publicadas)->not->toBeEmpty();

    foreach ($publicadas as $publicada) {
        $texto = json_encode($publicada->contenido_publicado, JSON_UNESCAPED_UNICODE);

        expect($texto)->not->toContain('Pendiente de redacción')
            ->and($texto)->not->toContain('$')
            ->and($texto)->not->toMatch('/\b\d+\s*(%|años|clientes|días|horas|pesos|MXN)/iu')
            ->and($publicada->seo_descripcion ?? '')->not->toContain('$');
    }
});

test('every initial section satisfies the closed section schema', function () {
    $paginas = ContenidoInicial::paginas(fn (string $archivo): int => ArchivoMedio::factory()->create()->id, MetodoIntentoPago::cases());

    foreach ($paginas as $slug => $pagina) {
        foreach ($pagina['secciones'] as $indice => $seccion) {
            $tipo = $seccion['tipo'];
            $datos = ['datos' => $seccion['datos']];

            expect(Validator::make($datos, EsquemaSecciones::reglas($tipo))->errors()->all())->toBe([], "{$slug} #{$indice} ({$tipo->value})")
                ->and(EsquemaSecciones::clavesNoPermitidas($tipo, $seccion['datos']))->toBe([])
                ->and($seccion['variante'])->toBeIn($tipo->variantes())
                ->and(array_diff(array_keys($seccion['efectos']), $tipo->efectosPermitidos()))->toBe([]);
        }

        expect(mb_strlen((string) $pagina['seo_descripcion']))->toBeLessThanOrEqual(170);
    }

    expect(TipoSeccion::Galeria->efectosPermitidos())->toContain('parallax');
});

test('the versioned photographs are optimized, credited and cover every image the initial content uses', function () {
    config(['krea.medios_iniciales' => database_path('seeders/medios')]);
    $manifiesto = PublicarContenidoInicial::manifiesto();

    expect(array_diff(ContenidoInicial::archivosUsados(), array_column($manifiesto, 'archivo')))->toBe([]);

    foreach ($manifiesto as $entrada) {
        expect(filesize(database_path('seeders/medios/'.$entrada['archivo'])))->toBeLessThanOrEqual(400 * 1024)
            ->and($entrada['alt'])->not->toBeEmpty()
            ->and($entrada['credito'])->toMatch('#^Foto: .+ / (Unsplash|Pexels)$#u')
            ->and($entrada['licencia'])->toBeIn(['Unsplash License', 'Pexels License'])
            ->and($entrada['origen'])->toStartWith('https://');
    }
});
