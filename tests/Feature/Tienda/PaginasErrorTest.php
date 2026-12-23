<?php

use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('an unknown address renders the branded 404 page with shared data', function () {
    $this->get('/esta-direccion-no-existe')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errores/Estado')
            ->where('estado', 404)
            ->where('referencia', null)
            ->has('auth'));
});

test('a missing product renders the branded 404 page', function () {
    $this->get(route('tienda.productos.show', 'no-existe'))
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('errores/Estado')->where('estado', 404));
});

test('a customer entering the ERP gets the branded 403 page', function () {
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    $this->actingAs($cliente)
        ->get(route('admin.panel'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('errores/Estado')->where('estado', 403));
});

test('inertia visits get the branded page even when they look like ajax requests', function () {
    $this->get('/esta-direccion-no-existe', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->assertNotFound()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'errores/Estado');
});

test('json requests keep the plain json error response', function () {
    $this->getJson('/esta-direccion-no-existe')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

test('server errors render the branded 500 page without shared data and with the correlation reference', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/prueba-error-500', fn () => throw new RuntimeException('Falla de prueba'));

    $respuesta = $this->get('/prueba-error-500');

    $respuesta->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errores/Estado')
            ->where('estado', 500)
            ->where('referencia', $respuesta->headers->get('X-Correlation-Id'))
            ->missing('auth')
            ->missing('empresa'));
    expect($respuesta->getContent())->not->toContain('Falla de prueba');
});

test('server errors keep the laravel debug page while debugging', function () {
    config(['app.debug' => true]);
    Route::middleware('web')->get('/prueba-error-500', fn () => throw new RuntimeException('Falla de prueba'));

    $respuesta = $this->get('/prueba-error-500')->assertStatus(500);

    expect($respuesta->getContent())->toContain('Falla de prueba');
});

test('maintenance mode renders the branded 503 page', function () {
    $this->app->maintenanceMode()->activate([]);

    try {
        $this->get(route('home'))
            ->assertServiceUnavailable()
            ->assertInertia(fn (Assert $page) => $page
                ->component('errores/Estado')
                ->where('estado', 503)
                ->missing('auth'));
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
});
