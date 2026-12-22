<?php

use App\Enums\TipoMultimedia;
use App\Models\MultimediaProducto;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->administrador = User::factory()->conRol('administrador')->create();
    $this->producto = Producto::factory()->create();
});

test('images are validated by type and size and the first one becomes the main image', function () {
    $ruta = route('admin.catalogo.productos.multimedia.store', $this->producto);

    $this->actingAs($this->administrador)
        ->post($ruta, ['tipo' => 'imagen', 'archivo' => UploadedFile::fake()->create('x.gif', 10, 'image/gif')])
        ->assertSessionHasErrors('archivo');

    $this->actingAs($this->administrador)
        ->post($ruta, ['tipo' => 'imagen', 'archivo' => UploadedFile::fake()->image('grande.jpg')->size(6000)])
        ->assertSessionHasErrors('archivo');

    $this->actingAs($this->administrador)
        ->post($ruta, ['tipo' => 'imagen', 'archivo' => UploadedFile::fake()->image('uno.webp'), 'texto_alternativo' => 'Frente'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->administrador)
        ->post($ruta, ['tipo' => 'imagen', 'archivo' => UploadedFile::fake()->image('dos.png')])
        ->assertSessionHasNoErrors();

    $imagenes = $this->producto->multimedia()->orderBy('id')->get();

    expect($imagenes)->toHaveCount(2)
        ->and($imagenes[0]->es_principal)->toBeTrue()
        ->and($imagenes[1]->es_principal)->toBeFalse()
        ->and($imagenes[0]->ruta)->toStartWith("catalogo/productos/{$this->producto->id}/");

    Storage::disk('public')->assertExists($imagenes[0]->ruta);
});

test('deleting media removes the file and promotes another image as main', function () {
    $ruta = route('admin.catalogo.productos.multimedia.store', $this->producto);
    $this->actingAs($this->administrador)->post($ruta, ['tipo' => 'imagen', 'archivo' => UploadedFile::fake()->image('uno.jpg')]);
    $this->actingAs($this->administrador)->post($ruta, ['tipo' => 'imagen', 'archivo' => UploadedFile::fake()->image('dos.jpg')]);
    [$principal, $segunda] = $this->producto->multimedia()->orderBy('id')->get();

    $this->actingAs($this->administrador)
        ->delete(route('admin.catalogo.productos.multimedia.destroy', [$this->producto, $principal]))
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing($principal->ruta);
    expect(MultimediaProducto::query()->whereKey($principal->id)->exists())->toBeFalse()
        ->and($segunda->refresh()->es_principal)->toBeTrue();
});

test('external videos only accept https youtube or vimeo links', function (string $url, bool $valida) {
    $respuesta = $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.multimedia.store', $this->producto), ['tipo' => 'video', 'url_externa' => $url]);

    $valida ? $respuesta->assertSessionHasNoErrors() : $respuesta->assertSessionHasErrors('url_externa');
    expect($this->producto->multimedia()->where('tipo', TipoMultimedia::Video)->exists())->toBe($valida);
})->with([
    ['https://www.youtube.com/watch?v=abc123', true],
    ['https://vimeo.com/123456', true],
    ['http://www.youtube.com/watch?v=abc123', false],
    ['https://evil.example.com/video.mp4', false],
    ['javascript:alert(1)', false],
]);

test('uploaded videos must be mp4 or webm', function () {
    $ruta = route('admin.catalogo.productos.multimedia.store', $this->producto);

    $this->actingAs($this->administrador)
        ->post($ruta, ['tipo' => 'video', 'archivo' => UploadedFile::fake()->create('clip.avi', 100, 'video/x-msvideo')])
        ->assertSessionHasErrors('archivo');

    $this->actingAs($this->administrador)
        ->post($ruta, ['tipo' => 'video'])
        ->assertSessionHasErrors('archivo');
});

test('personalization surcharges require the price permission', function () {
    $editor = User::factory()->conRol('ventas')->create()->givePermissionTo('catalogo.productos.editar');
    $ruta = route('admin.catalogo.productos.personalizacion.store', $this->producto);
    $datos = ['etiqueta' => 'Color de hilo', 'tipo' => 'seleccion', 'valores' => [['valor' => 'Rojo'], ['valor' => 'Azul']]];

    $this->actingAs($editor)->post($ruta, [...$datos, 'costo_adicional' => '20.00'])->assertSessionHasErrors('costo_adicional');
    $this->actingAs($editor)->post($ruta, $datos)->assertSessionHasNoErrors();

    $opcion = OpcionPersonalizacion::query()->sole();
    expect($opcion->costo_adicional_centavos)->toBe(0)->and($opcion->valores()->count())->toBe(2);

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.personalizacion.update', [$this->producto, $opcion]), [
            ...$datos,
            'costo_adicional' => '20.00',
            'valores' => [['id' => $opcion->valores()->first()?->id, 'valor' => 'Rojo', 'costo_adicional' => '5.50']],
        ])
        ->assertSessionHasNoErrors();

    expect($opcion->refresh()->costo_adicional_centavos)->toBe(2000)
        ->and($opcion->valores()->sole()->costo_adicional_centavos)->toBe(550);
});

test('selection options need at least one value', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.personalizacion.store', $this->producto), ['etiqueta' => 'Talla', 'tipo' => 'seleccion', 'valores' => []])
        ->assertSessionHasErrors('valores');
});

test('reordering media is deterministic even with repeated order values', function () {
    $elementos = collect(range(1, 3))->map(fn (int $indice) => MultimediaProducto::query()->create([
        'producto_id' => $this->producto->id,
        'tipo' => TipoMultimedia::Video,
        'url_externa' => "https://youtu.be/video{$indice}",
        'orden' => 0,
        'es_principal' => false,
    ]));
    [$a, $b, $c] = $elementos->all();

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.multimedia.reordenar', $this->producto), ['ids' => [$c->id, $a->id, $b->id]])
        ->assertSessionHasNoErrors();

    expect($this->producto->multimedia()->orderBy('orden')->pluck('id')->all())->toBe([$c->id, $a->id, $b->id])
        ->and($this->producto->multimedia()->orderBy('orden')->pluck('orden')->all())->toBe([0, 1, 2]);
});

test('reordering media rejects incomplete or foreign id lists', function () {
    $propio = MultimediaProducto::query()->create([
        'producto_id' => $this->producto->id, 'tipo' => TipoMultimedia::Video, 'url_externa' => 'https://youtu.be/a', 'orden' => 0, 'es_principal' => false,
    ]);
    $ajeno = MultimediaProducto::query()->create([
        'producto_id' => Producto::factory()->create()->id, 'tipo' => TipoMultimedia::Video, 'url_externa' => 'https://youtu.be/b', 'orden' => 0, 'es_principal' => false,
    ]);
    $ruta = route('admin.catalogo.productos.multimedia.reordenar', $this->producto);

    $this->actingAs($this->administrador)->put($ruta, ['ids' => [$propio->id, $ajeno->id]])->assertSessionHasErrors('ids');
    $this->actingAs(User::factory()->conRol('ventas')->create())->put($ruta, ['ids' => [$propio->id]])->assertForbidden();
});
