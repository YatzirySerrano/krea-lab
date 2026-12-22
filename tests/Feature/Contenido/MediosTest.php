<?php

use App\Enums\TipoMultimedia;
use App\Models\ArchivoMedio;
use App\Models\EscenaProceso;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use App\Models\User;
use App\Services\Contenido\ProcesadorImagenes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->administrador = User::factory()->conRol('administrador')->create();
});

test('images are stored as WebP variants on the public disk and the original stays private', function () {
    if (! ProcesadorImagenes::soportaWebp()) {
        $this->markTestSkipped('GD sin soporte WebP en este entorno.');
    }

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.medios.store'), [
            'archivo' => UploadedFile::fake()->image('taller.jpg', 1600, 900),
            'texto_alternativo' => 'Impresora 3D fabricando una pieza',
            'foco_x' => 40,
            'foco_y' => 60,
        ])
        ->assertSessionHasNoErrors();

    $medio = ArchivoMedio::query()->sole();

    expect($medio->tipo)->toBe(TipoMultimedia::Imagen)
        ->and(array_column($medio->variantes ?? [], 'ancho'))->toBe([480, 960, 1440, 1600])
        ->and($medio->ancho)->toBe(1600)
        ->and($medio->alto)->toBe(900)
        ->and($medio->ruta)->toEndWith('/1600.webp')
        ->and($medio->subido_por)->toBe($this->administrador->id);

    foreach ($medio->variantes ?? [] as $variante) {
        Storage::disk('public')->assertExists($variante['ruta']);
        expect(Storage::disk('public')->mimeType($variante['ruta']))->toBe('image/webp');
    }

    Storage::disk('local')->assertExists((string) $medio->ruta_original);
    Storage::disk('public')->assertMissing((string) $medio->ruta_original);
});

test('uploads are validated by type, size and accessibility', function (Closure $archivo, array $extra, string $error) {
    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.medios.store'), ['archivo' => $archivo(), 'texto_alternativo' => 'Descripción', ...$extra])
        ->assertSessionHasErrors($error);

    expect(ArchivoMedio::query()->count())->toBe(0);
})->with([
    'pdf' => [fn () => UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf'), [], 'archivo'],
    'svg with script' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), [], 'archivo'],
    'disguised php' => [fn () => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'), [], 'archivo'],
    'image too large' => [fn () => UploadedFile::fake()->image('enorme.jpg', 100, 100)->size(9 * 1024), [], 'archivo'],
    'video too large' => [fn () => UploadedFile::fake()->create('video.mp4', 51 * 1024, 'video/mp4'), [], 'archivo'],
    'missing alt text' => [fn () => UploadedFile::fake()->image('foto.jpg', 100, 100), ['texto_alternativo' => ''], 'texto_alternativo'],
    'html in alt text' => [fn () => UploadedFile::fake()->image('foto.jpg', 100, 100), ['texto_alternativo' => '<b>x</b>'], 'texto_alternativo'],
    'focal point out of range' => [fn () => UploadedFile::fake()->image('foto.jpg', 100, 100), ['foco_x' => 140], 'foco_x'],
    'poster on an image' => [fn () => UploadedFile::fake()->image('foto.jpg', 100, 100), ['poster' => UploadedFile::fake()->image('p.jpg', 10, 10)], 'poster'],
]);

test('decorative images do not need alt text and serialize with an empty alt', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.medios.store'), [
            'archivo' => UploadedFile::fake()->image('textura.png', 300, 200),
            'es_decorativa' => true,
            'texto_alternativo' => 'se ignora',
        ])
        ->assertSessionHasNoErrors();

    expect(ArchivoMedio::query()->sole()->texto_alternativo)->toBeNull();
});

test('a media file in use cannot be deleted; an unused one is removed with its files', function () {
    $enUso = ArchivoMedio::factory()->create();
    EscenaProceso::factory()->create(['archivo_medio_id' => $enUso->id]);
    $enSeccion = ArchivoMedio::factory()->create();
    SeccionContenido::factory()->for(PaginaContenido::factory(), 'pagina')->create([
        'tipo' => 'manifiesto', 'variante' => 'centrado', 'datos' => ['texto' => 'x', 'medio_id' => $enSeccion->id],
    ]);
    $libre = ArchivoMedio::factory()->create();
    Storage::disk('public')->put($libre->ruta, 'contenido');

    $this->actingAs($this->administrador)->delete(route('admin.contenido.medios.destroy', $enUso))->assertSessionHasErrors('medio');
    $this->actingAs($this->administrador)->delete(route('admin.contenido.medios.destroy', $enSeccion))->assertSessionHasErrors('medio');
    $this->actingAs($this->administrador)->delete(route('admin.contenido.medios.destroy', $libre))->assertSessionHasNoErrors();

    expect(ArchivoMedio::query()->pluck('id')->all())->toEqualCanonicalizing([$enUso->id, $enSeccion->id]);
    Storage::disk('public')->assertMissing($libre->ruta);
});

test('the media library requires its permission', function () {
    $usuario = User::factory()->conRol('ventas')->create()->givePermissionTo('contenido.paginas.editar');

    $this->actingAs($usuario)
        ->post(route('admin.contenido.medios.store'), ['archivo' => UploadedFile::fake()->image('foto.jpg', 50, 50), 'texto_alternativo' => 'x'])
        ->assertForbidden();
});
