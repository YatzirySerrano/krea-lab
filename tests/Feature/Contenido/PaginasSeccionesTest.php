<?php

use App\Enums\TipoSeccion;
use App\Models\PaginaContenido;
use App\Models\RegistroAuditoria;
use App\Models\SeccionContenido;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
});

/**
 * @param  array<string, mixed>  $datos
 * @return array<string, mixed>
 */
function seccionLlamado(array $datos = [], array $extra = []): array
{
    return [
        'tipo' => 'llamado',
        'variante' => 'centrado',
        'superficie' => 'crema',
        'efectos' => ['revelado' => true],
        'datos' => [...['titulo' => 'Cuéntanos tu idea', 'texto' => null], ...$datos],
        'visible' => true,
        ...$extra,
    ];
}

test('content screens and actions require their own permissions', function () {
    $pagina = PaginaContenido::factory()->create();
    $consulta = User::factory()->conRol('ventas')->create()->givePermissionTo('contenido.paginas.consultar');
    $editor = User::factory()->conRol('ventas')->create()->givePermissionTo(['contenido.paginas.consultar', 'contenido.paginas.editar']);

    $this->actingAs(User::factory()->conRol('ventas')->create())->get(route('admin.contenido.paginas.index'))->assertForbidden();
    $this->actingAs($consulta)->get(route('admin.contenido.paginas.edit', $pagina))->assertOk();
    $this->actingAs($consulta)->post(route('admin.contenido.paginas.secciones.store', $pagina), seccionLlamado())->assertForbidden();
    $this->actingAs($editor)->post(route('admin.contenido.paginas.secciones.store', $pagina), seccionLlamado())->assertSessionHasNoErrors();
    $this->actingAs($editor)->post(route('admin.contenido.paginas.publicar', $pagina))->assertForbidden();
    $this->actingAs($editor)->put(route('admin.contenido.paginas.seo', $pagina), ['seo_titulo' => 'X'])->assertForbidden();

    foreach (['medios', 'lineas', 'escenas', 'preguntas', 'banners'] as $recurso) {
        $this->actingAs($editor)->get(route("admin.contenido.{$recurso}.index"))->assertForbidden();
    }
});

test('a section is validated against the closed schema of its type', function (array $entrada, string $error) {
    $pagina = PaginaContenido::factory()->create();

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.paginas.secciones.store', $pagina), $entrada)
        ->assertSessionHasErrors($error);

    expect(SeccionContenido::query()->where('pagina_contenido_id', $pagina->id)->count())->toBe(0);
})->with([
    'unknown type' => [['tipo' => 'html_libre', 'variante' => 'x', 'superficie' => 'crema', 'efectos' => [], 'datos' => []], 'tipo'],
    'unknown field' => [seccionLlamado(['script' => 'alert(1)']), 'datos.script'],
    'unknown link subfield' => [seccionLlamado(['cta_primario' => ['texto' => 'Ir', 'url' => '/catalogo', 'onclick' => 'x']]), 'datos.cta_primario.onclick'],
    'html in a text field' => [seccionLlamado(['titulo' => '<img src=x onerror=alert(1)>']), 'datos.titulo'],
    'javascript link' => [seccionLlamado(['cta_primario' => ['texto' => 'Ir', 'url' => 'javascript:alert(1)']]), 'datos.cta_primario.url'],
    'protocol relative link' => [seccionLlamado(['cta_primario' => ['texto' => 'Ir', 'url' => '//malicioso.example']]), 'datos.cta_primario.url'],
    'missing required field' => [seccionLlamado(['titulo' => null]), 'datos.titulo'],
    'variant of another type' => [seccionLlamado([], ['variante' => 'escena']), 'variante'],
    'effect not allowed for the type' => [seccionLlamado([], ['efectos' => ['escena3d' => true]]), 'efectos.escena3d'],
    'unknown surface' => [seccionLlamado([], ['superficie' => 'morado']), 'superficie'],
]);

test('valid sections are stored normalized and the type cannot change on update', function () {
    $pagina = PaginaContenido::factory()->create();

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.paginas.secciones.store', $pagina), [
            'tipo' => 'hero',
            'variante' => 'escena',
            'superficie' => 'marino',
            'efectos' => ['revelado' => true, 'escena3d' => '1'],
            'datos' => ['titular' => 'Si lo puedes imaginar, podemos darle forma', 'cta_primario' => ['texto' => 'Ver catálogo', 'url' => '/catalogo']],
        ])
        ->assertSessionHasNoErrors();

    $seccion = SeccionContenido::query()->where('pagina_contenido_id', $pagina->id)->sole();

    expect($seccion->tipo)->toBe(TipoSeccion::Hero)
        ->and($seccion->efectos)->toEqual(['revelado' => true, 'parallax' => false, 'escena3d' => true])
        ->and($seccion->datos)->toEqual([
            'titular' => 'Si lo puedes imaginar, podemos darle forma',
            'subtitulo' => null,
            'eslogan' => null,
            'cta_primario' => ['texto' => 'Ver catálogo', 'url' => '/catalogo'],
            'cta_secundario' => null,
            'medio_respaldo_id' => null,
        ]);

    $this->actingAs($this->administrador)
        ->put(route('admin.contenido.paginas.secciones.update', [$pagina, $seccion]), [...seccionLlamado(), 'variante' => 'escena', 'datos' => ['titular' => 'Otro']])
        ->assertSessionHasErrors('tipo');

    $otraPagina = PaginaContenido::factory()->create();
    $this->actingAs($this->administrador)
        ->delete(route('admin.contenido.paginas.secciones.destroy', [$otraPagina, $seccion]))
        ->assertNotFound();
});

test('the public only sees the published snapshot; draft edits wait for the next publication', function () {
    $pagina = PaginaContenido::factory()->create(['slug' => 'nosotros-prueba']);
    $seccion = SeccionContenido::factory()->for($pagina, 'pagina')->create(['datos' => ['titulo' => 'Versión uno']]);
    SeccionContenido::factory()->for($pagina, 'pagina')->create(['visible' => false, 'orden' => 2, 'datos' => ['titulo' => 'Oculta']]);

    $this->get(route('tienda.paginas.show', 'nosotros-prueba'))->assertNotFound();

    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.publicar', $pagina))->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(route('tienda.paginas.show', 'nosotros-prueba'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('tienda/Pagina')
            ->has('pagina.secciones', 1)
            ->where('pagina.secciones.0.datos.titulo', 'Versión uno')
            ->where('pagina.seo.indexable', true));

    $this->actingAs($this->administrador)
        ->put(route('admin.contenido.paginas.secciones.update', [$pagina, $seccion]), [...seccionLlamado(['titulo' => 'Versión dos']), 'tipo' => null])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->administrador)->get(route('admin.contenido.paginas.vista-previa', $pagina))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vistaPrevia', true)
            ->where('pagina.secciones.0.datos.titulo', 'Versión dos')
            ->where('pagina.seo.indexable', false));

    auth()->logout();
    $this->get(route('tienda.paginas.show', 'nosotros-prueba'))
        ->assertInertia(fn (Assert $page) => $page->where('pagina.secciones.0.datos.titulo', 'Versión uno'));

    $this->get(route('admin.contenido.paginas.vista-previa', $pagina))->assertRedirect(route('login'));

    expect(RegistroAuditoria::query()->where('modulo', 'contenido')->where('accion', 'publicar')->where('entidad_id', (string) $pagina->id)->exists())->toBeTrue();

    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.despublicar', $pagina))->assertSessionHasNoErrors();
    auth()->logout();
    $this->get(route('tienda.paginas.show', 'nosotros-prueba'))->assertNotFound();
});

test('a page without visible sections cannot be published', function () {
    $pagina = PaginaContenido::factory()->create();
    SeccionContenido::factory()->for($pagina, 'pagina')->create(['visible' => false]);

    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.publicar', $pagina))->assertSessionHasErrors('pagina');

    expect($pagina->refresh()->contenido_publicado)->toBeNull();
});

test('sections are reordered only with the complete list of the page', function () {
    $pagina = PaginaContenido::factory()->create();
    $a = SeccionContenido::factory()->for($pagina, 'pagina')->create(['orden' => 1]);
    $b = SeccionContenido::factory()->for($pagina, 'pagina')->create(['orden' => 2]);
    $ajena = SeccionContenido::factory()->create();

    $this->actingAs($this->administrador)
        ->put(route('admin.contenido.paginas.secciones.reordenar', $pagina), ['secciones' => [$b->id, $ajena->id]])
        ->assertSessionHasErrors('secciones');

    $this->actingAs($this->administrador)
        ->put(route('admin.contenido.paginas.secciones.reordenar', $pagina), ['secciones' => [$b->id, $a->id]])
        ->assertSessionHasNoErrors();

    expect($pagina->secciones()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

test('legal pages show a pending notice and are not indexed until the published version is approved', function () {
    $pagina = PaginaContenido::factory()->legal()->create(['slug' => 'aviso-prueba']);
    $seccion = SeccionContenido::factory()->textoLargo()->for($pagina, 'pagina')->create();
    $sinPermiso = User::factory()->conRol('ventas')->create()->givePermissionTo(['contenido.paginas.consultar', 'contenido.paginas.publicar']);

    $this->actingAs($sinPermiso)->post(route('admin.contenido.paginas.aprobar', $pagina))->assertForbidden();
    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.aprobar', $pagina))->assertSessionHasErrors('pagina');
    $this->actingAs($sinPermiso)->post(route('admin.contenido.paginas.publicar', $pagina))->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(route('tienda.paginas.show', 'aviso-prueba'))
        ->assertInertia(fn (Assert $page) => $page->where('pagina.pendienteAprobacion', true)->where('pagina.seo.indexable', false));
    $this->get(route('tienda.sitemap'))->assertDontSee('aviso-prueba');

    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.aprobar', $pagina))->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(route('tienda.paginas.show', 'aviso-prueba'))
        ->assertInertia(fn (Assert $page) => $page->where('pagina.pendienteAprobacion', false)->where('pagina.seo.indexable', true));
    $this->get(route('tienda.sitemap'))->assertSee(route('tienda.paginas.show', 'aviso-prueba'));

    expect(RegistroAuditoria::query()->where('accion', 'aprobar_legal')->where('entidad_id', (string) $pagina->id)->sole()->usuario_id)->toBe($this->administrador->id);

    // Publicar una versión distinta invalida la aprobación anterior.
    $seccion->update(['datos' => ['titulo' => null, 'markdown' => 'Texto modificado.']]);
    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.publicar', $pagina));
    auth()->logout();

    $this->get(route('tienda.paginas.show', 'aviso-prueba'))
        ->assertInertia(fn (Assert $page) => $page->where('pagina.pendienteAprobacion', true)->where('pagina.seo.indexable', false));
});

test('page slugs are unique, not reserved, and the home page keeps its type and slug', function () {
    $inicio = PaginaContenido::query()->where('tipo', 'inicio')->sole();

    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.store'), ['titulo' => 'Admin', 'slug' => 'admin', 'tipo' => 'institucional'])->assertSessionHasErrors('slug');
    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.store'), ['titulo' => 'Contacto', 'slug' => 'contacto', 'tipo' => 'institucional'])->assertSessionHasErrors('slug');
    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.store'), ['titulo' => 'Inicio 2', 'slug' => 'inicio-2', 'tipo' => 'inicio'])->assertSessionHasErrors('tipo');
    $this->actingAs($this->administrador)->put(route('admin.contenido.paginas.update', $inicio), ['titulo' => 'Portada', 'slug' => 'otra'])->assertSessionHasErrors('slug');

    $this->actingAs($this->administrador)->post(route('admin.contenido.paginas.store'), ['titulo' => 'Política', 'slug' => 'politica-nueva', 'tipo' => 'legal'])->assertSessionHasNoErrors();

    expect(PaginaContenido::query()->where('slug', 'politica-nueva')->sole()->requiere_aprobacion_legal)->toBeTrue();
});

test('the seeder creates only drafts clearly marked as pending', function () {
    expect(PaginaContenido::query()->where('estado', 'publicada')->exists())->toBeFalse()
        ->and(PaginaContenido::query()->whereIn('slug', ['inicio', 'impresion-3d', 'corte-laser', 'aviso-de-privacidad', 'terminos-y-condiciones'])->count())->toBe(5)
        ->and(PaginaContenido::query()->where('tipo', 'legal')->where('requiere_aprobacion_legal', false)->exists())->toBeFalse();

    $legal = SeccionContenido::query()->whereHas('pagina', fn ($q) => $q->where('slug', 'aviso-de-privacidad'))->sole();
    expect($legal->datos['markdown'])->toContain('Pendiente de redacción y aprobación legal');

    $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('tienda/Inicio')->has('pagina.secciones', 0));
});
