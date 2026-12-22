<?php

use App\Models\Banner;
use App\Models\LineaNegocio;
use App\Models\PreguntaFrecuente;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
});

test('business lines get a unique slug and reject html', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.lineas.store'), ['titulo' => 'Impresión 3D', 'resumen' => 'Resumen', 'publicada' => true, 'disponible' => true])
        ->assertSessionHasNoErrors();

    expect(LineaNegocio::query()->where('slug', 'impresion-3d-2')->exists())->toBeTrue();

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.lineas.store'), ['titulo' => 'X', 'resumen' => '<script>alert(1)</script>'])
        ->assertSessionHasErrors('resumen');
});

test('faq answers are plain text', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.preguntas.store'), ['pregunta' => '¿Hacen envíos?', 'respuesta' => '<a href="javascript:x">sí</a>'])
        ->assertSessionHasErrors('respuesta');

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.preguntas.store'), ['pregunta' => '¿Hacen envíos?', 'respuesta' => "Línea uno\nLínea dos", 'publicada' => true])
        ->assertSessionHasNoErrors();

    expect(PreguntaFrecuente::query()->sole()->respuesta)->toBe("Línea uno\nLínea dos");
});

test('banners store their window in UTC and only current ones reach the store', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.banners.store'), [
            'texto' => 'Anuncio vigente',
            'enlace_texto' => 'Ver',
            'enlace_url' => '/catalogo',
            'inicia_en' => now('America/Mexico_City')->subDay()->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasNoErrors();

    Banner::factory()->create(['texto' => 'Futuro', 'inicia_en' => now()->addDay()]);
    Banner::factory()->create(['texto' => 'Vencido', 'termina_en' => now()->subMinute()]);
    Banner::factory()->create(['texto' => 'Oculto', 'visible' => false]);

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.banners.store'), ['texto' => 'Malo', 'enlace_texto' => 'x', 'enlace_url' => 'javascript:alert(1)'])
        ->assertSessionHasErrors('enlace_url');

    auth()->logout();

    $this->get(route('tienda.catalogo'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('tienda.anuncios', 1)
            ->where('tienda.anuncios.0.texto', 'Anuncio vigente')
            ->where('tienda.anuncios.0.enlace', ['texto' => 'Ver', 'url' => '/catalogo']));
});
