<?php

use App\Http\Responses\RespuestaNeutraRecuperacionContrasena;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

test('registration is rate limited per ip', function () {
    config(['seguridad.limites.registro' => 2]);

    foreach (range(1, 2) as $intento) {
        $this->post(route('register.store'), ['name' => 'X', 'email' => "no-valido-{$intento}"])->assertSessionHasErrors();
        auth()->logout();
    }

    $this->post(route('register.store'), ['name' => 'X', 'email' => 'otro'])->assertTooManyRequests();
});

test('password reset requests do not reveal whether an account exists and are rate limited', function () {
    Notification::fake();
    config(['seguridad.limites.recuperacion_contrasena' => 2]);
    $usuario = User::factory()->create();

    $this->post(route('password.email'), ['email' => $usuario->email])
        ->assertSessionHas('status', RespuestaNeutraRecuperacionContrasena::MENSAJE)
        ->assertSessionHasNoErrors();
    $this->post(route('password.email'), ['email' => 'nadie@example.com'])
        ->assertSessionHas('status', RespuestaNeutraRecuperacionContrasena::MENSAJE)
        ->assertSessionHasNoErrors();
    $this->post(route('password.email'), ['email' => 'otro@example.com'])->assertTooManyRequests();
});

test('login is also limited per ip across different emails', function () {
    foreach (range(1, 20) as $intento) {
        $this->post(route('login.store'), ['email' => "persona{$intento}@example.com", 'password' => 'x']);
    }

    $this->post(route('login.store'), ['email' => 'persona21@example.com', 'password' => 'x'])->assertTooManyRequests();
});

test('public search is rate limited', function () {
    config(['seguridad.limites.busqueda_publica' => 2]);

    $this->get(route('tienda.buscar', ['q' => 'taza']))->assertOk();
    $this->get(route('tienda.buscar', ['q' => 'taza']))->assertOk();
    $this->get(route('tienda.buscar', ['q' => 'taza']))->assertTooManyRequests();
});

test('any route named as an export is rate limited per user', function () {
    config(['seguridad.limites.exportaciones' => 1]);
    Route::middleware('web')->get('/_prueba/exportar', fn () => 'csv')->name('admin.prueba.exportar');

    $this->get('/_prueba/exportar')->assertOk();
    $this->get('/_prueba/exportar')->assertTooManyRequests();
});

test('staff accounts cannot delete themselves while customers can', function () {
    $superadministrador = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    $this->actingAs($superadministrador)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('password');
    expect($superadministrador->fresh())->not->toBeNull();

    $this->actingAs($cliente)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors();
    expect($cliente->fresh())->toBeNull();
});

test('two-factor authentication is required for the erp in production even if the setting disables it', function () {
    config(['krea.seguridad.exigir_2fa_erp' => false]);
    $administrador = User::factory()->create();
    $administrador->assignRole('administrador');

    $this->actingAs($administrador)->get(route('admin.panel'))->assertOk();

    app()->detectEnvironment(fn () => 'production');

    $this->actingAs($administrador)->get(route('admin.panel'))->assertRedirect(route('security.edit'));
});
